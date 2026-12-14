<?php
namespace App\Editorial;

use App\Models\Article;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Auth;

final class Access
{
    public function role(): ?string
    {
        $id = Auth::id();
        if (!$id) return null;
        $site = app(CurrentSite::class)->get();
        $request = request();
        $key = 'editorial.role.'.$site->id.'.'.$id;
        $read = $request->isMethodSafe();
        if ($read && $request->attributes->has($key)) return $request->attributes->get($key);
        $role = $site->members()->where('users.id', $id)->value('website_members.role');
        if ($read) $request->attributes->set($key, $role);
        return $role;
    }

    public function permissions(): array
    {
        $role = $this->role();
        $site = app(CurrentSite::class)->id();
        $key = 'editorial.permissions.'.$site.'.'.Auth::id().'.'.$role;
        if (request()->isMethodSafe() && request()->attributes->has($key)) {
            return request()->attributes->get($key);
        }
        $permissions = app(EditorialRoles::class)->permissions($site, $role);
        if (request()->isMethodSafe()) request()->attributes->set($key, $permissions);
        return $permissions;
    }

    public function custom(): bool { return EditorialRoles::custom($this->role()); }
    public function member(): bool
    {
        return in_array($this->role(), ['owner','editor','contributor'], true)
            || ($this->custom() && $this->permissions() !== []);
    }
    public function can(string $permission): bool { return in_array($permission, $this->permissions(), true); }
    public function requirePermission(string $permission): void { abort_unless($this->can($permission), 403); }
    public function publisher(): bool { return $this->can('articles.publish'); }
    public function requirePublisher(): void { $this->requirePermission('articles.publish'); }
    public function requireOwner(): void { abort_unless($this->role() === 'owner', 403); }
    public function canReadArticles(): bool
    {
        return $this->publisher() || $this->can('articles.review') || $this->can('articles.draft');
    }
    public function allArticles(): bool { return $this->publisher() || $this->can('articles.review'); }
    public function canCreateArticles(): bool { return $this->publisher() || $this->can('articles.draft'); }

    public function article(Article $article): void
    {
        abort_unless((int)$article->website_id === app(CurrentSite::class)->id(), 404);
        if ($this->custom() && $article->isShortFormat()) {
            abort_unless($this->can('shorts.manage'), 404);
        }
        abort_unless($this->allArticles() || ($this->can('articles.draft') && (int)$article->user_id === (int)Auth::id()), 404);
    }

    public function editable(Article $article): void
    {
        $this->article($article);
        abort_unless($this->publisher() || in_array($article->status, ['draft','review'], true), 403);
    }

    /**
     * Additional default-deny gate for custom roles. All existing resource,
     * entitlement and owner checks still run. Unknown routes are not delegated.
     */
    public function permitsCustomRoute(?string $route): bool
    {
        if (!$this->custom()) return true;
        if (!$this->member()) return false;
        if (in_array($route, ['admin.index','admin.activity','publisher.password.change','publisher.password.save'], true)) return true;
        if (in_array($route, ['admin.create','admin.store'], true)) return $this->canCreateArticles();
        if (in_array($route, ['admin.preview','admin.previewImage','admin.edit','admin.update','admin.revisions','admin.autosave','admin.autosave.save','admin.autosave.discard'], true)) return $this->canReadArticles();
        if ($route === 'admin.restoreRevision') return $this->publisher();
        if ($route === 'admin.editorUpload') return $this->publisher();
        if (in_array($route, ['admin.generate','admin.applySuggestion','admin.approve','admin.revoke','admin.previewThumbnail','admin.previewAudio','admin.aiStatus','admin.aiJobs','admin.translationEdit','admin.translationSave'], true)) {
            return $this->publisher() && $this->can('articles.ai');
        }
        if (in_array($route, ['editorial.media.editor-picker','editorial.media.image'], true)) {
            return $this->publisher() || $this->can('media.manage') || $this->can('notices.manage') || $this->can('cms.content');
        }
        $groups = [
            'categories.delete' => ['editorial.categories.delete'],
            'categories.manage' => ['editorial.categories','editorial.categories.create','editorial.categories.update'],
            'media.manage' => ['editorial.media','editorial.media.upload','editorial.media.update','editorial.media.download'],
            'comments.moderate' => ['reader.moderate','reader.screen','reader.decide'],
            'shorts.manage' => ['publisher.shorts','publisher.shorts.save','publisher.shorts.edit'],
            'notices.manage' => ['editorial.notices','editorial.notices.new','editorial.notices.edit','editorial.notices.store','editorial.notices.update','editorial.notices.delete'],
            'ads.manage' => ['editorial.ads','editorial.ads.new','editorial.ads.media','editorial.ads.edit','editorial.ads.create','editorial.ads.update','editorial.ads.optimisation','editorial.ads.status','editorial.sponsorship.articles','editorial.sponsorship.article.save','editorial.sponsorship.report','editorial.sponsorship.share','editorial.sponsorship.csv'],
            'analytics.view' => ['editorial.analytics','editorial.analytics.export'],
            'newsletter.manage' => ['publisher.readerSettings','publisher.readerSettings.save'],
            'ai.automation' => ['admin.automation','admin.automation.save'],
            'cms.content' => ['cms.index','cms.create','cms.store','cms.edit','cms.save','cms.translate','cms.ai.draft'],
        ];
        foreach ($groups as $permission => $routes) {
            if (in_array($route, $routes, true)) return $this->can($permission);
        }
        return false;
    }
}
