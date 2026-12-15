<?php

namespace Tests\Feature;

use App\Editorial\EditorialRoles;
use App\Models\Article;
use App\Models\Category;
use App\Models\Licence;
use App\Models\Organisation;
use App\Models\Plan;
use App\Models\User;
use App\Models\Website;
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DynamicEditorialRolesTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        config(['remote.mode' => false, 'lnn.platform_host' => 'admin.example.org',
            'lnn.public_host' => 'www.example.org', 'lnn.publisher_base_domain' => 'sites.example.org']);
        $plan = Plan::create(['name' => 'Newsroom', 'code' => 'dynamic-roles', 'features' => ['cms'],
            'website_limit' => 5, 'editor_limit' => 10, 'active' => true]);
        $org = Organisation::create(['name' => 'Publication', 'slug' => 'publication']);
        Licence::create(['organisation_id' => $org->id, 'plan_id' => $plan->id, 'kind' => 'complimentary',
            'status' => 'active', 'starts_at' => now()->subDay()]);
        $site = Website::create(['organisation_id' => $org->id, 'name' => 'Publication',
            'domain' => 'publication.sites.example.org', 'active' => true, 'domain_verified_at' => now()]);
        $other = Website::create(['organisation_id' => $org->id, 'name' => 'Other',
            'domain' => 'other.sites.example.org', 'active' => true, 'domain_verified_at' => now()]);
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@example.org', 'password' => 'fixture-owner-password', 'role' => 'editor'])->fresh();
        $staff = User::create(['name' => 'Staff', 'email' => 'staff@example.org', 'password' => 'fixture-staff-password', 'role' => 'editor'])->fresh();
        $site->members()->attach($owner->id, ['role' => 'owner']);
        $site->members()->attach($staff->id, ['role' => 'contributor']);
        $other->members()->attach($owner->id, ['role' => 'owner']);
        $category = app(CurrentSite::class)->run($site, fn () => Category::create(['slug' => 'news', 'name_ne' => 'समाचार', 'name_en' => 'News']));
        return [$site, $other, $owner, $staff, $category];
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user, 'web')->withSession(['publisher_session_version' => (int) $user->session_version]);
    }

    public function test_owner_can_create_assign_edit_and_delete_custom_roles_without_granting_commercial_access(): void
    {
        [$site, $other, $owner, $staff] = $this->fixture();
        $url = 'https://'.$site->domain.'/newsroom';
        $this->signIn($owner);
        $this->post($url.'/staff/roles', ['name' => 'Comment moderator', 'permissions' => ['comments.moderate']])
            ->assertRedirect()->assertSessionHasNoErrors();
        $role = DB::table('website_editorial_roles')->where('website_id', $site->id)->firstOrFail();
        $this->get($url.'/staff')->assertOk()->assertSee('Comment moderator')->assertSee('Roles &amp; permissions', false);
        $this->post($url.'/staff/'.$staff->id, ['role' => $role->role_key])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('website_members', ['website_id' => $site->id, 'user_id' => $staff->id, 'role' => $role->role_key]);
        $this->delete($url.'/staff/roles/'.$role->role_key, ['confirmed' => '1'])->assertSessionHasErrors('role');

        $this->signIn($staff);
        $this->get($url)->assertOk()->assertSee('Comments &amp; moderation', false)->assertDontSee('New article')->assertDontSee('Billing &amp; AI services', false);
        $this->get($url.'/comments')->assertOk();
        foreach (['/articles/create','/categories','/media','/staff','/billing','/storage','/website-management','/integrations'] as $path) {
            $this->get($url.$path)->assertForbidden();
        }
        $this->post($url.'/staff/roles', ['name' => 'Escalate', 'permissions' => ['articles.publish']])->assertForbidden();

        $this->signIn($owner);
        $this->post($url.'/staff/roles/'.$role->role_key, ['name' => 'Category manager', 'permissions' => ['categories.manage']])
            ->assertRedirect()->assertSessionHasNoErrors();
        $foreign = app(EditorialRoles::class)->save($other->id, null, 'Foreign role', ['articles.publish']);
        $this->post($url.'/staff/'.$staff->id, ['role' => $foreign])->assertSessionHasErrors('role');
        $this->post($url.'/staff/'.$staff->id, ['role' => 'owner'])->assertSessionHasErrors('role');
        $this->assertDatabaseHas('website_members', ['website_id' => $site->id, 'user_id' => $staff->id, 'role' => $role->role_key]);

        $this->signIn($staff);
        $this->get($url.'/categories')->assertOk();
        $this->get($url.'/comments')->assertForbidden();

        $this->signIn($owner);
        $this->post($url.'/staff/'.$staff->id, ['role' => 'contributor'])->assertRedirect()->assertSessionHasNoErrors();
        $this->delete($url.'/staff/roles/'.$role->role_key, ['confirmed' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('website_editorial_roles', ['website_id' => $site->id, 'role_key' => $role->role_key]);
        $this->assertDatabaseHas('website_editorial_roles', ['website_id' => $other->id, 'role_key' => $foreign]);
    }

    public function test_article_roles_enforce_own_drafts_review_and_publication_permissions(): void
    {
        [$site, , $owner, $staff, $category] = $this->fixture();
        $url = 'https://'.$site->domain.'/newsroom';
        $article = app(CurrentSite::class)->run($site, fn () => Article::create([
            'user_id' => $owner->id, 'category_id' => $category->id, 'title' => 'Other author draft',
            'slug' => 'other-author-draft', 'body' => 'Editorial draft content', 'status' => 'draft', 'revision' => 1,
        ]));
        $roles = app(EditorialRoles::class);
        $draft = $roles->save($site->id, null, 'Reporter', ['articles.draft']);
        $review = $roles->save($site->id, null, 'Reviewer', ['articles.review']);
        $publish = $roles->save($site->id, null, 'Publisher', ['articles.publish']);
        $site->members()->updateExistingPivot($staff->id, ['role' => $draft]);
        $this->signIn($staff);
        $this->get($url.'/articles/create')->assertOk();
        $this->get($url.'/articles/'.$article->id.'/edit')->assertNotFound();
        $payload = ['title' => 'My article', 'body' => 'My article body', 'category_id' => $category->id, 'status' => 'published'];
        $this->post($url.'/articles', $payload)->assertSessionHasErrors('status');
        $this->post($url.'/articles', array_replace($payload, ['status' => 'draft']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('articles', ['website_id' => $site->id, 'title' => 'My article', 'status' => 'draft', 'user_id' => $staff->id]);

        $site->members()->updateExistingPivot($staff->id, ['role' => $review]);
        $this->get($url.'/articles/'.$article->id.'/edit')->assertOk();
        $this->get($url.'/articles/create')->assertForbidden();
        $this->put($url.'/articles/'.$article->id, $payload + ['revision' => 1])->assertSessionHasErrors('status');

        $site->members()->updateExistingPivot($staff->id, ['role' => $publish]);
        $this->get($url.'/articles/'.$article->id.'/edit')->assertOk()->assertDontSee('AI editorial tools');
        $this->post($url.'/articles/'.$article->id.'/ai/summary')->assertForbidden();
        $this->get($url.'/shorts')->assertForbidden();
        $this->get($url.'/categories')->assertForbidden();
        $this->put($url.'/articles/'.$article->id, $payload + ['revision' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('articles', ['id' => $article->id, 'status' => 'published']);
    }

    public function test_staff_suspension_removal_and_existing_email_reuse_preserve_identity(): void
    {
        [$site, $other, $owner, $staff] = $this->fixture();
        $url = 'https://'.$site->domain.'/newsroom';
        $password = $staff->password;
        $other->members()->attach($staff->id,['role'=>'contributor']);
        $this->signIn($owner);
        $this->post($url.'/staff/'.$staff->id,['role'=>'suspended'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('website_members',['website_id'=>$site->id,'user_id'=>$staff->id,'role'=>'suspended']);
        $this->signIn($staff);
        $this->get($url)->assertForbidden();
        $this->get('https://'.$other->domain.'/newsroom')->assertOk();
        $this->signIn($owner);
        $this->post($url.'/staff/'.$staff->id,['role'=>'editor'])->assertRedirect()->assertSessionHasNoErrors();
        $this->delete($url.'/staff/'.$owner->id,['confirmed'=>'1'])->assertForbidden();
        $this->delete($url.'/staff/'.$staff->id,['confirmed'=>'1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('website_members',['website_id'=>$site->id,'user_id'=>$staff->id]);
        $this->assertDatabaseHas('website_members',['website_id'=>$other->id,'user_id'=>$staff->id,'role'=>'contributor']);
        $this->post($url.'/staff/existing',['email'=>$staff->email,'role'=>'contributor','confirmed'=>'1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('website_members',['website_id'=>$site->id,'user_id'=>$staff->id,'role'=>'contributor']);
        $this->assertSame($password,$staff->fresh()->password);
        $this->assertDatabaseCount('users',2);
        $this->signIn($staff);
        $this->delete($url.'/staff/'.$owner->id,['confirmed'=>'1'])->assertForbidden();
    }

    public function test_newsroom_login_without_tenant_captcha_and_logout_remain_private(): void
    {
        [$site, $other, $owner] = $this->fixture();
        config(['reader.captcha_enabled'=>true,'reader.captcha_site_key'=>null,'reader.captcha_secret'=>null]);
        $url = 'https://'.$site->domain;
        $this->get($url.'/login')->assertOk()->assertDontSee('session-activity-url')->assertHeader('Cache-Control','no-store, private');
        $this->post($url.'/login',['email'=>$owner->email,'password'=>'fixture-owner-password'])
            ->assertRedirect($url.'/newsroom')->assertSessionHas('publisher_session_site',$site->id);
        $this->get($url.'/newsroom')->assertOk()->assertSee('session-activity-url');
        $this->get($url.'/')->assertOk()->assertDontSee('session-activity-url');
        $this->post($url.'/logout')->assertRedirect($url.'/');
        $this->assertGuest('web');
        $this->get($url.'/login')->assertOk();
    }

    public function test_bound_newsroom_session_cannot_switch_to_another_publisher(): void
    {
        [$site,$other,$owner] = $this->fixture();
        $this->signIn($owner);
        $this->withSession(['publisher_session_site'=>$site->id]);
        $this->get('https://'.$other->domain.'/newsroom')->assertRedirect('https://'.$other->domain.'/login');
        $this->assertGuest('web');
    }

    public function test_owner_editorial_and_management_navigation_are_separate(): void
    {
        [$site, , $owner] = $this->fixture();
        $this->signIn($owner);
        $url = 'https://'.$site->domain.'/newsroom';
        $this->get($url)->assertOk()->assertSee('Staff &amp; roles', false)
            ->assertDontSee('Storage &amp; backups', false)->assertDontSee('CDN delivery')
            ->assertDontSee('Billing &amp; AI services', false)->assertDontSee('WordPress migration');
        $this->get($url.'/website-management')->assertOk()->assertSee('Storage &amp; backups', false)
            ->assertSee('CDN delivery')->assertSee('WordPress migration')->assertDontSee('New article');
    }
}
