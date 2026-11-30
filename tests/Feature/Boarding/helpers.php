<?php

/*
| Helpers shared by the boarding test files (loaded with require_once, so declared once).
*/

require_once __DIR__.'/../Pickup/helpers.php';

use App\Actions\Boarding\SetUpHouses;
use App\Models\Bed;
use App\Models\House;
use App\Models\Stream;
use App\Models\Student;

/**
 * A boys' house with one dormitory of four beds.
 *
 * @return array{House, list<Bed>}
 */
function boardingHouse(string $name = 'Aggrey House'): array
{
    $setUp = app(SetUpHouses::class);
    $house = $setUp->saveHouse($name, 'boys');
    $dormitory = $setUp->addDormitory($house, 'Dorm A');
    $setUp->addBeds($dormitory, 1, 4);

    return [$house, array_values($dormitory->beds()->get()->all())];
}

function boarder(string $first, Stream $stream): Student
{
    $student = chatChild($first, $stream);
    $student->forceFill(['residence' => 'boarding'])->save();

    return $student;
}
