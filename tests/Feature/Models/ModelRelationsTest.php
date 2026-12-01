<?php

declare(strict_types=1);

use App\Enums\OrganizationRole;
use App\Models\BacteriaObservation;
use App\Models\Lab;
use App\Models\LabLevel;
use App\Models\Organization;
use App\Models\Sample;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

test('model relations resolve to their related classes', function () {
    $lab = Lab::factory()->create();
    $sample = Sample::factory()->for($lab)->create();
    $level = LabLevel::factory()->create();
    $bacteriaObservation = BacteriaObservation::factory()->create();

    expect($sample->labLevel())->toBeInstanceOf(BelongsTo::class)
        ->and($sample->observations())->toBeInstanceOf(HasMany::class)
        ->and($level->labShelf())->toBeInstanceOf(BelongsTo::class)
        ->and($level->samples())->toBeInstanceOf(HasMany::class)
        ->and($bacteriaObservation->bacteria())->toBeInstanceOf(BelongsTo::class);
});

test('an organization reports the role of a member', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($user->id, ['role' => OrganizationRole::Admin->value]);

    expect($organization->roleFor($user))->toBe(OrganizationRole::Admin)
        ->and($organization->roleFor(User::factory()->create()))->toBeNull();
});

test('the organization policy grants view and management by role', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->users()->attach($owner->id, ['role' => OrganizationRole::Owner->value]);
    $organization->users()->attach($member->id, ['role' => OrganizationRole::Member->value]);

    expect(Gate::forUser($owner)->allows('view', $organization))->toBeTrue()
        ->and(Gate::forUser($owner)->allows('manageLabs', $organization))->toBeTrue()
        ->and(Gate::forUser($member)->allows('view', $organization))->toBeTrue()
        ->and(Gate::forUser($member)->allows('manageLabs', $organization))->toBeFalse();
});
