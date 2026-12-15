<?php

use App\Domain\Accreditation\Models\AccreditationEvidenceItem;
use Illuminate\Database\Eloquent\Builder;

it('limits campus evidence queries to shared and active-campus records', function (): void {
    $nested = Mockery::mock(Builder::class);
    $nested->shouldReceive('whereNull')->once()->with('campus_id')->andReturnSelf();
    $nested->shouldReceive('orWhere')->once()->with('campus_id', 'campus-123')->andReturnSelf();

    $builder = Mockery::mock(Builder::class);
    $builder->shouldReceive('where')
        ->once()
        ->with(Mockery::on(function ($constraint) use ($nested): bool {
            $constraint($nested);

            return true;
        }))
        ->andReturnSelf();

    $result = (new AccreditationEvidenceItem())->scopeVisibleToCampus($builder, 'campus-123');

    expect($result)->toBe($builder);
});

it('leaves institution-wide evidence queries unrestricted by campus', function (): void {
    $builder = Mockery::mock(Builder::class);
    $builder->shouldNotReceive('where');

    $result = (new AccreditationEvidenceItem())->scopeVisibleToCampus($builder, null);

    expect($result)->toBe($builder);
});
