<?php

use App\Domain\Operations\Actions\ManageLibraryCategories;
use App\Domain\Operations\Models\LibraryCategory;
use App\Domain\Operations\Models\LibraryItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('P3-T01 T21 T22 creates empty scoped categories with case insensitive uniqueness', function (): void {
    $runtime = runtimeTenantContext('p3-category-create');
    $action = app(ManageLibraryCategories::class);
    expect($action->categories()->count())->toBe(0);
    $category = $action->save($runtime['actor'], 'Science');
    expect($category->name)->toBe('Science');
    expect(fn () => $action->save($runtime['actor'], ' science '))->toThrow(ValidationException::class);
    $action->save($runtime['actor'], 'Physics', (string) $category->getKey());
    expect($category->refresh()->name)->toBe('Physics');
    expect(DB::table('audit_events')->where('aggregate_type', 'library_category')->count())->toBe(2);
});

it('P3-T23 T24 rejects foreign assignments and protects referenced categories', function (): void {
    $first = runtimeTenantContext('p3-category-first');
    $action = app(ManageLibraryCategories::class);
    $category = $action->save($first['actor'], 'Science');
    $item = LibraryItem::query()->create([
        'institution_id' => $first['institution_id'],
        'campus_id' => $first['campus_id'],
        'accession_number' => 'P3-001',
        'barcode' => 'P3-001',
        'title' => 'Science book',
        'status' => 'available',
    ]);
    $action->assign($first['actor'], (string) $item->getKey(), (string) $category->getKey());
    expect($item->refresh()->library_category_id)->toBe($category->getKey());
    expect(fn () => $action->remove($first['actor'], (string) $category->getKey()))->toThrow(ValidationException::class);
    $second = runtimeTenantContext('p3-category-second');
    expect(LibraryCategory::query()->find($category->getKey()))->toBeNull();
    expect(fn () => $action->assign($second['actor'], (string) $item->getKey(), (string) $category->getKey()))->toThrow(ModelNotFoundException::class);
    activateTestTenantContext($first);
    $action->assign($first['actor'], (string) $item->getKey(), null);
    $action->remove($first['actor'], (string) $category->getKey());
    expect($action->categories()->count())->toBe(0);
});

it('P3-T25 T26 filters and paginates categories and denies unauthorized writes', function (): void {
    $runtime = runtimeTenantContext('p3-category-list');
    $action = app(ManageLibraryCategories::class);
    $action->save($runtime['actor'], 'Science');
    $action->save($runtime['actor'], 'Science fiction');
    $action->save($runtime['actor'], 'History');
    $this->getJson('/api/v1/operations/library-categories?q=science&per_page=1', $runtime['headers'])
        ->assertOk()->assertJsonPath('total', 2)->assertJsonCount(1, 'data');
    activateTestTenantContext($runtime);
    DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey())->update(['permissions' => json_encode(['operations.library.read'], JSON_THROW_ON_ERROR)]);
    expect(fn () => $action->save($runtime['actor'], 'Forbidden'))->toThrow(AuthorizationException::class);
});

it('P3-T27 forces row level security on category storage', function (): void {
    runtimeTenantContext('p3-category-rls');
    $row = DB::selectOne("SELECT relrowsecurity::int AS enabled, relforcerowsecurity::int AS forced FROM pg_class WHERE oid = 'library_categories'::regclass");
    expect((int) $row->enabled)->toBe(1)->and((int) $row->forced)->toBe(1);
});
