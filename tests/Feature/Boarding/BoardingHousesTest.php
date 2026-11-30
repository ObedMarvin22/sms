<?php

require_once __DIR__.'/helpers.php';

use App\Actions\Boarding\AllocateBed;
use App\Actions\Boarding\BoardingRules;
use App\Actions\Boarding\SetUpHouses;
use App\Enums\RoleKey;
use App\Livewire\Boarding\Houses;
use App\Models\BedAllocation;
use App\Models\Dormitory;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| Sprint 8 step 6: boarding. Houses with house masters, dormitories and beds; boarders in beds,
| one at a time, with history kept.
*/

beforeEach(function () {
    setUpPickupSchool();
    $this->onSchool($this->school);
    $this->shs = chatStream('Primary 6');
    $this->head = User::factory()->for($this->school)->withTwoFactor()->create();
    $this->head->assignRole(RoleKey::Headteacher->value);
    [$this->house, $this->beds] = boardingHouse();
    $this->kwame = boarder('Kwame', $this->shs);
    $this->yaw = boarder('Yaw', $this->shs);
});

describe('setting up', function () {
    it('creates houses, dormitories and numbered beds, without duplicates', function () {
        $setUp = app(SetUpHouses::class);
        $dorm = $this->house->dormitories()->sole();

        expect($this->beds)->toHaveCount(4)
            ->and($setUp->addBeds($dorm, 3, 6))->toBe(2) // 3 and 4 exist
            ->and(fn () => $setUp->saveHouse('Aggrey House', null))->toThrow(ValidationException::class)
            ->and(fn () => $setUp->addDormitory($this->house, 'Dorm A'))->toThrow(ValidationException::class);
    });

    it('sets house masters, active staff only', function () {
        $master = chatTeacher('Kojo Addo', role: RoleKey::HouseMaster);
        app(SetUpHouses::class)->setMasters($this->house, [$master->id]);

        expect($this->house->masters()->pluck('staff.id')->all())->toBe([$master->id])
            ->and(BoardingRules::houseIdsMasteredBy(userOf($master)))->toBe([$this->house->id]);
    });
});

describe('beds', function () {
    it('puts a boarder in a bed and shows their house', function () {
        app(AllocateBed::class)->handle($this->head, $this->kwame, $this->beds[0]);

        expect(BoardingRules::houseOf($this->kwame)?->is($this->house))->toBeTrue();
    });

    it('refuses a day student and a taken bed', function () {
        $day = chatChild('Ama', $this->shs);
        app(AllocateBed::class)->handle($this->head, $this->kwame, $this->beds[0]);

        expect(fn () => app(AllocateBed::class)->handle($this->head, $day, $this->beds[1]))->toThrow(ValidationException::class, 'day student')
            ->and(fn () => app(AllocateBed::class)->handle($this->head, $this->yaw, $this->beds[0]))->toThrow(ValidationException::class, 'taken by Kwame');
    });

    it('moves a boarder, keeping the old allocation as history', function () {
        app(AllocateBed::class)->handle($this->head, $this->kwame, $this->beds[0]);
        $this->travel(3)->days();
        app(AllocateBed::class)->handle($this->head, $this->kwame, $this->beds[2]);

        expect(BedAllocation::where('student_id', $this->kwame->id)->count())->toBe(2)
            ->and(BedAllocation::current()->where('student_id', $this->kwame->id)->sole()->bed_id)->toBe($this->beds[2]->id)
            ->and($this->beds[0]->currentAllocation()->exists())->toBeFalse();
    });

    it('keeps a used bed, removes a never-used one', function () {
        app(AllocateBed::class)->handle($this->head, $this->kwame, $this->beds[0]);
        app(AllocateBed::class)->release($this->head, $this->kwame);

        expect(fn () => app(SetUpHouses::class)->removeBed($this->beds[0]->fresh()))->toThrow(ValidationException::class, 'kept for the record');
        app(SetUpHouses::class)->removeBed($this->beds[3]);
        expect($this->house->dormitories()->sole()->beds()->count())->toBe(3);
    });

    it('is for boarding staff and heads only', function () {
        app(AllocateBed::class)->handle(userOf(chatTeacher('Efua Darko', classOf: $this->shs)), $this->kwame, $this->beds[0]);
    })->throws(AuthorizationException::class);
});

describe('the screen', function () {
    it('sets up a house and puts a boarder in a bed', function () {
        $this->actingAs($this->head);

        Livewire::test(Houses::class)
            ->assertSee('Aggrey House')
            ->assertSee('2 boarders have no bed yet')
            ->call('openBed', $this->beds[1]->id)
            ->set('boarderSearch', 'Yaw')
            ->assertSee('Yaw Owusu')
            ->call('allocate', $this->yaw->id)
            ->assertHasNoErrors()
            ->assertSee('1 boarder has no bed yet');

        expect(BoardingRules::houseOf($this->yaw)?->name)->toBe('Aggrey House');
    });

    it('adds a house with its masters and a dormitory with beds', function () {
        $master = chatTeacher('Abena Kyei', role: RoleKey::HouseMaster);
        $this->actingAs($this->head);

        $page = Livewire::test(Houses::class)
            ->call('startHouse')
            ->set('houseForm', ['name' => 'Kwegyir House', 'gender' => 'girls'])
            ->set('masterIds', [(string) $master->id])
            ->call('saveHouse')
            ->assertHasNoErrors()
            ->set('dormitoryName', 'Dorm 1')
            ->call('addDormitory');

        $dorm = Dormitory::where('name', 'Dorm 1')->sole();
        $page->set("beds.{$dorm->id}", ['from' => '1', 'to' => '10'])->call('addBeds', $dorm->id)->assertHasNoErrors();

        expect($dorm->beds()->count())->toBe(10);
    });

    it('is forbidden to class teachers', function () {
        $this->actingAs(userOf(chatTeacher('Efua Darko', classOf: $this->shs)));

        Livewire::test(Houses::class)->assertForbidden();
    });
});
