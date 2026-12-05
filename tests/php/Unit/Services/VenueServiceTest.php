<?php

namespace FluentEvent\Tests\Unit\Services;

use FluentEvent\App\Services\VenueService;
use FluentEvent\Tests\TestCase;

class VenueServiceTest extends TestCase
{
    public function test_the_full_address_joins_the_parts_and_skips_empty_ones()
    {
        $this->assertSame('12 Kingsway, London WC2B 6XF, United Kingdom', VenueService::fullAddress([
            'address' => '12 Kingsway', 'city' => 'London', 'zip_code' => 'WC2B 6XF', 'country' => 'United Kingdom',
        ]));
        $this->assertSame('12 Kingsway, WC2B 6XF', VenueService::fullAddress(['address' => ' 12 Kingsway ', 'zip_code' => 'WC2B 6XF']));
        $this->assertSame('', VenueService::fullAddress([]));
    }
}
