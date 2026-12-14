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
