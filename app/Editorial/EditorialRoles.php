<?php

namespace App\Editorial;

use App\Models\Website;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EditorialRoles
{
    // Fixed capabilities; publishers define their own role names and choose permissions.
    // No commercial, owner-management or platform-admin permission is delegable.
    public const PERMISSIONS = [
        'articles.draft' => 'Write own drafts and submit for review',
        'articles.review' => 'View all articles and edit drafts in review',
        'articles.publish' => 'Full article editing and publication (including inline media and bylines)',
        'articles.ai' => 'Generate, edit and approve article AI outputs (requires full article publishing)',
        'categories.manage' => 'Create and edit categories',
        'categories.delete' => 'Retire categories',
        'media.manage' => 'Manage the media library',
        'comments.moderate' => 'Moderate and screen reader comments',
        'shorts.manage' => 'Create, edit and publish shorts (requires full article publishing)',
        'notices.manage' => 'Manage public website notices',
        'ads.manage' => 'Manage advertisements and sponsorship reports',
        'analytics.view' => 'View and export publisher analytics',
        'newsletter.manage' => 'Manage newsletters and subscriber list',
        'ai.automation' => 'Configure editorial AI automation',
        'cms.content' => 'Create, edit and publish non-news website content, including AI drafts',
    ];

    public const EDITOR = ['articles.draft','articles.review','articles.publish','articles.ai',
        'categories.manage','media.manage','comments.moderate','shorts.manage','notices.manage','cms.content'];
    public const CONTRIBUTOR = ['articles.draft'];

    public static function custom(?string $role): bool
    {
        return is_string($role) && preg_match('/^custom-[a-f0-9]{8}$/D', $role) === 1;
    }

    public function roles(int $site)
    {
        return DB::table('website_editorial_roles')->where('website_id', $site)->orderBy('name')->get()
            ->map(function ($role) {
                $role->permissions = $this->decode($role->permissions);
                return $role;
            });
    }

    private function decode(mixed $value): array
    {
        try {
            $decoded = json_decode((string) $value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return [];
        }
        if (!is_array($decoded) || !array_is_list($decoded)) {
            return [];
        }
        return array_values(array_intersect(array_keys(self::PERMISSIONS), $decoded));
    }

    public function permissions(int $site, ?string $role): array
    {
        return match ($role) {
            'owner' => array_keys(self::PERMISSIONS),
            'editor' => self::EDITOR,
            'contributor' => self::CONTRIBUTOR,
            default => self::custom($role) ? $this->decode(DB::table('website_editorial_roles')
                ->where('website_id', $site)->where('role_key', $role)->value('permissions')) : [],
        };
    }

    public function assignable(int $site, string $role): bool
    {
        return in_array($role, ['editor', 'contributor'], true)
            || (self::custom($role) && DB::table('website_editorial_roles')->where('website_id', $site)
                ->where('role_key', $role)->exists());
    }

    public function save(int $site, ?string $key, string $name, array $permissions): string
    {
        return DB::transaction(function () use ($site, $key, $name, $permissions) {
            Website::whereKey($site)->lockForUpdate()->firstOrFail();
            $name = trim($name);
            if ($name === '' || in_array(strtolower($name), ['owner', 'editor', 'contributor', 'superadmin', 'platform admin'], true)
                || !$permissions || array_diff($permissions, array_keys(self::PERMISSIONS))) {
                throw ValidationException::withMessages(['permissions' => 'Choose a distinct custom role name and valid editorial permissions.']);
            }
            if (in_array('categories.delete', $permissions, true) && !in_array('categories.manage', $permissions, true)) {
                throw ValidationException::withMessages(['permissions' => 'Category retirement requires category management permission.']);
            }
            if ((in_array('articles.ai', $permissions, true) || in_array('shorts.manage', $permissions, true))
                && !in_array('articles.publish', $permissions, true)) {
                throw ValidationException::withMessages(['permissions' => 'Article AI and shorts require full article publication permission.']);
            }
            $duplicates = DB::table('website_editorial_roles')->where('website_id', $site)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]);
            if ($key !== null) {
                $duplicates->where('role_key', '!=', $key);
            }
            if ($duplicates->exists()) {
                throw ValidationException::withMessages(['name' => 'This role name is already used.']);
            }
            $values = ['name' => $name, 'permissions' => json_encode(array_values(array_unique($permissions)), JSON_THROW_ON_ERROR), 'updated_at' => now()];
            if ($key === null) {
                $key = 'custom-'.bin2hex(random_bytes(4));
                DB::table('website_editorial_roles')->insert($values + ['website_id' => $site, 'role_key' => $key, 'created_at' => now()]);
            } else {
                abort_unless(self::custom($key), 404);
                abort_unless(DB::table('website_editorial_roles')->where('website_id', $site)->where('role_key', $key)->exists(), 404);
                DB::table('website_editorial_roles')->where('website_id', $site)->where('role_key', $key)->update($values);
            }
            return $key;
        }, 3);
    }

    public function delete(int $site, string $key): void
    {
        DB::transaction(function () use ($site, $key) {
            Website::whereKey($site)->lockForUpdate()->firstOrFail();
            abort_unless(self::custom($key), 404);
            if (DB::table('website_members')->where('website_id', $site)->where('role', $key)->exists()) {
                throw ValidationException::withMessages(['role' => 'Reassign the members of this role before deleting it.']);
            }
            abort_unless(DB::table('website_editorial_roles')->where('website_id', $site)->where('role_key', $key)->delete() === 1, 404);
        }, 3);
    }
}
