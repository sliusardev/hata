<?php

use App\Models\User;
use Hata\Hata;
use Hata\Resources\RelationManagers\ReturnAddress;
use Hata\Resources\Resources;
use Tests\Fixtures\Resources\Maker;

beforeEach(function () {
    seedRolesAndPermissions();
    $this->actingAs(User::factory()->withRole('super-admin')->create());
});

it('accepts a parent\'s edit page only in the panel the child\'s page is in', function () {
    $bosch = new Maker;
    $bosch->forceFill(['name' => 'Bosch'])->save();
    $machines = app(Resources::class)->get('machines');
    $return = "/admin/resources/makers/{$bosch->id}/edit?relation=machines";

    // the machines are in both panels; the makers, whose manager lists them, only in the admin
    expect(ReturnAddress::parse($return, Hata::panel('admin'), $machines))->not->toBeNull()
        ->and(ReturnAddress::parse($return, Hata::panel('partners'), $machines))->toBeNull()
        ->and(ReturnAddress::parse("/partners/makers/{$bosch->id}/edit?relation=machines", Hata::panel('partners'), $machines))->toBeNull();
});
