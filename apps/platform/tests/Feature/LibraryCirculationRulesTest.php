<?php

use App\Domain\Operations\Actions\IssueLibraryLoan;
use App\Domain\Operations\Actions\ManageLibraryCategories;
use App\Domain\Operations\Actions\ReturnLibraryLoan;
use App\Domain\Operations\Models\LibraryItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('enforces category circulation limits and computes capped overdue fines from the issue-time rule', function (): void {
    $runtime = runtimeTenantContext('library-circulation-rules');
    $category = app(ManageLibraryCategories::class)->save($runtime['actor'], 'Science');
    $rule = ['library_category_id' => $category->getKey(), 'borrower_type' => 'student', 'loan_days' => 7, 'max_active_loans' => 1, 'grace_days' => 1, 'daily_fine_minor' => 100, 'max_fine_minor' => 250, 'currency' => 'PKR'];
    $url = '/api/v1/operations/library-circulation-rules';
    $this->putJson($url, $rule, $runtime['headers'])->assertOk();
    activateTestTenantContext($runtime);
    $items = [];
    foreach (['RULE-001', 'RULE-002'] as $code) {
        $items[] = LibraryItem::query()->create(['institution_id' => $runtime['institution_id'], 'campus_id' => $runtime['campus_id'], 'library_category_id' => $category->getKey(), 'accession_number' => $code, 'barcode' => $code, 'title' => 'Synthetic book', 'status' => 'available']);
    }

    $input = ['borrower_type' => 'student', 'borrower_id' => (string) Str::uuid7(), 'loan_key' => 'library-rule-loan-0001', 'issued_at' => '2026-12-01T00:00:00Z', 'due_at' => '2026-12-08T00:00:00Z', 'condition_out_checksum' => hash('sha256', 'condition')];
    $issue = app(IssueLibraryLoan::class);
    expect(fn () => $issue->handle($runtime['actor'], $items[0], [...$input, 'due_at' => '2026-12-09T00:00:00Z']))->toThrow(ValidationException::class);
    $loan = $issue->handle($runtime['actor'], $items[0], $input)['loan'];
    expect(fn () => $issue->handle($runtime['actor'], $items[1], [...$input, 'loan_key' => 'library-rule-loan-0002']))->toThrow(ValidationException::class);

    $this->putJson($url, [...$rule, 'daily_fine_minor' => 1], $runtime['headers'])->assertOk();
    activateTestTenantContext($runtime);
    $returned = app(ReturnLibraryLoan::class)->handle($runtime['actor'], $loan, ['returned_at' => '2026-12-12T00:00:00Z', 'fine_minor' => 0, 'condition_in_checksum' => hash('sha256', 'returned'), 'item_status' => 'available']);
    expect((int) $returned->fine_minor)->toBe(250);

    $other = runtimeTenantContext('library-circulation-other');
    $this->getJson($url, $other['headers'])->assertOk()->assertJsonPath('total', 0);
    $this->putJson($url, $rule, $other['headers'])->assertNotFound();
});
