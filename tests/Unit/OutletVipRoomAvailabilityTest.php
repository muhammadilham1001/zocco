<?php

namespace Tests\Unit;

use App\Models\Outlet;
use PHPUnit\Framework\TestCase;

class OutletVipRoomAvailabilityTest extends TestCase
{
    public function test_vip_room_is_available_only_at_elpico_and_heritage_outlets(): void
    {
        $this->assertTrue((new Outlet(['name' => 'Zocco Elpico']))->supportsVipRoom());
        $this->assertTrue((new Outlet(['name' => 'Zocco Heritage']))->supportsVipRoom());
        $this->assertFalse((new Outlet(['name' => 'Madbaker']))->supportsVipRoom());
        $this->assertFalse((new Outlet(['name' => 'Zocco Sulfat']))->supportsVipRoom());
    }
}
