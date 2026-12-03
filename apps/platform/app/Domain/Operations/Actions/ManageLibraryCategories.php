<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\LibraryCategory;
use App\Domain\Operations\Models\LibraryItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageLibraryCategories
{
    /** @return array{tenant_id:string,institution_id:string,campus_id:string} */
    public function scope(): array
    {
        $context = app(TenantContext::class);
        $institution = $context->institutionId();
        $campus = $context->campusId();
        abort_unless(is_string($institution) && is_string($campus), 422, 'School context is required.');

        return ['tenant_id' => $context->tenantId(), 'institution_id' => $institution, 'campus_id' => $campus];
    }

    /** @return Builder<LibraryCategory> */
    public function categories(): Builder
    {
        return LibraryCategory::query()->where($this->scope());
    }

    private function authorize(User $actor): void
    {
        $this->scope();
        Gate::forUser($actor)->authorize('operations.library.categories.manage');
    }

    private function lockScope(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [implode(':', $this->scope()).':library_categories']);
    }

    public function save(User $actor, string $name, ?string $id = null): LibraryCategory
    {
        $this->authorize($actor);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 160) {
            throw ValidationException::withMessages(['name' => 'Enter a category name of 1 to 160 characters.']);
        }

        return DB::transaction(function () use ($actor, $name, $id): LibraryCategory {
            $this->lockScope();
            $category = $id === null ? new LibraryCategory($this->scope()) : $this->categories()->lockForUpdate()->findOrFail($id);
            $duplicate = $this->categories()->whereRaw('lower(btrim(name)) = lower(?)', [$name]);
            if ($id !== null) {
                $duplicate->where('id', '!=', $id);
            }
            if ($duplicate->exists()) {
                throw ValidationException::withMessages(['name' => 'This category already exists in the campus.']);
            }
            $before = $category->exists ? ['name' => $category->name] : [];
            $category->name = $name;
            if (! $category->exists || $category->isDirty()) {
                $category->save();
                $this->audit($actor, $id === null ? 'created' : 'updated', (string) $category->getKey(), $before, ['name' => $name]);
            }

            return $category;
        }, attempts: 3);
    }

    public function remove(User $actor, string $id): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($actor, $id): void {
            $this->lockScope();
            $category = $this->categories()->lockForUpdate()->findOrFail($id);
            if (LibraryItem::query()->where('library_category_id', $id)->exists()) {
                throw ValidationException::withMessages(['category' => 'Reassign the books before deleting this category.']);
            }
            $this->audit($actor, 'deleted', $id, ['name' => $category->name], []);
            $category->delete();
        }, attempts: 3);
    }

    public function assign(User $actor, string $itemId, ?string $categoryId): LibraryItem
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $itemId, $categoryId): LibraryItem {
            $this->lockScope();
            if ($categoryId !== null) {
                $this->categories()->lockForUpdate()->findOrFail($categoryId);
            }
            $item = LibraryItem::query()->where($this->scope())->lockForUpdate()->findOrFail($itemId);
            $before = $item->library_category_id;
            if ($before !== $categoryId) {
                $item->library_category_id = $categoryId;
                $item->save();
                $this->audit($actor, 'assigned', $itemId, ['library_category_id' => $before], ['library_category_id' => $categoryId], 'library_item');
            }

            return $item;
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function audit(User $actor, string $event, string $id, array $before, array $after, string $type = 'library_category'): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $this->scope()['tenant_id'],
            'actor_id' => $actor->getKey(),
            'action' => 'operations.library.category_'.$event,
            'aggregate_type' => $type,
            'aggregate_id' => $id,
            'before' => $before,
            'after' => $after,
            'metadata' => [],
            'occurred_at' => now(),
        ]);
    }
}
