<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A project has its own member list. Workspace membership alone never opens
 * a project: both an active workspace membership and a project_members row
 * are needed. Written only by the TaskFlow actions.
 */
class Project extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProjectMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'project_members')->withTimestamps();
    }

    public function board(): HasOne
    {
        return $this->hasOne(Board::class)->oldestOfMany();
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function labels(): HasMany
    {
        return $this->hasMany(Label::class)->orderBy('name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /** Projects the user can open: a project_members row and an active workspace membership. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('members', fn (Builder $q) => $q->where('user_id', $user->getKey()))
            ->whereHas('workspace.memberships', fn (Builder $q) => $q->active()->where('user_id', $user->getKey()));
    }

    public function hasMember(User|int $user): bool
    {
        $id = $user instanceof User ? $user->getKey() : $user;

        return $this->members()->where('user_id', $id)->exists();
    }

    /**
     * Users who can be assigned work: project members who still have an
     * active membership in the workspace.
     */
    public function eligibleUsers(): Builder
    {
        return User::query()
            ->whereIn('id', $this->members()->select('user_id'))
            ->whereIn('id', Membership::query()->active()->where('workspace_id', $this->workspace_id)->select('user_id'))
            ->orderBy('name');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
