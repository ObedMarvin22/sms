<?php

use App\Enums\PickupPersonStatus;
use App\Models\Homework;
use App\Models\PermissionSlip;
use App\Models\PickupPerson;
use App\Models\PickupRestriction;
use App\Models\School;
use App\Models\SchoolDocument;
use App\Support\Tenancy\CurrentSchool;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoPickupSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

it('gives Greenhill homework, a pickup person with the demo PIN, a restriction, a slip and a document, once', function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class); // includes DemoPickupSeeder
    $greenhill = School::where('subdomain', 'greenhill')->sole();
    $counts = fn () => app(CurrentSchool::class)->runFor($greenhill, fn () => [
        Homework::count(), PickupPerson::count(), PickupRestriction::count(), PermissionSlip::count(), SchoolDocument::count(),
    ]);

    app(CurrentSchool::class)->runFor($greenhill, function () {
        $person = PickupPerson::sole();
        expect(Homework::count())->toBe(2)
            ->and($person->status)->toBe(PickupPersonStatus::Active)
            ->and(Hash::check(DemoPickupSeeder::PIN, (string) $person->pin_hash))->toBeTrue()
            ->and($person->photo_path)->not->toBeNull()
            ->and(PickupRestriction::count())->toBe(1)
            ->and(PermissionSlip::sole()->cost_pesewas)->toBe(3000)
            ->and(SchoolDocument::count())->toBe(1);
    });

    $before = $counts();
    $this->seed(DemoPickupSeeder::class);
    expect($counts())->toBe($before);
});
