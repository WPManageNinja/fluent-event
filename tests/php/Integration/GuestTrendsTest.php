<?php

namespace FluentEvent\Tests\Integration;

use FluentEvent\App\Models\Guest;
use FluentEvent\Tests\IntegrationTestCase;

/**
 * The dashboard's guest chart: any range the admin picks is drawn in full, by day, month or year.
 * The site's own guests stay in the database, so each test counts what its guest adds.
 */
class GuestTrendsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actAs($this->createAdmin());
    }

    private function guestCreatedAt($date)
    {
        $guest = $this->createGuest($this->createEvent());

        Guest::query()->where('id', $guest->id)->update(['created_at' => $date . ' 10:00:00']);
    }

    private function addedIn($bucket, $start, $end, callable $addGuest)
    {
        $before = $this->trends($start, $end);
        $addGuest();
        $after = $this->trends($start, $end);

        $before = array_combine(array_map('strval', $before['xAxisData']), $before['series'][0]['data']);
        $after = array_combine(array_map('strval', $after['xAxisData']), $after['series'][0]['data']);

        $this->assertSame(1, array_sum($after) - array_sum($before));

        return $after[$bucket] - $before[$bucket];
    }

    private function trends($start, $end)
    {
        $response = $this->rest('GET', 'reports/guest-trends', ['start_date' => $start, 'end_date' => $end]);

        $this->assertSame(200, $response['status'], wp_json_encode($response['data']));

        return $response['data'];
    }

    public function test_a_range_of_decades_keeps_its_start_and_is_drawn_by_year()
    {
        $trends = $this->trends('2001-01-01', '2026-10-10');

        $this->assertSame('year', $trends['granularity']);
        $this->assertSame(['start' => '2001-01-01', 'end' => '2026-10-10'], $trends['range']);
        $this->assertSame(array_map('strval', range(2001, 2026)), array_map('strval', $trends['xAxisData']));

        $this->assertSame(1, $this->addedIn('2010', '2001-01-01', '2026-10-10', function () {
            $this->guestCreatedAt('2010-05-01');
        }));
    }

    public function test_a_range_of_a_few_years_is_drawn_by_month()
    {
        $trends = $this->trends('2024-01-01', '2026-12-31');

        $this->assertSame('month', $trends['granularity']);
        $this->assertCount(36, $trends['xAxisData']);
        $this->assertSame(1, $this->addedIn('2025-03', '2024-01-01', '2026-12-31', function () {
            $this->guestCreatedAt('2025-03-15');
        }));
    }

    public function test_a_range_of_a_few_weeks_is_drawn_by_day()
    {
        $trends = $this->trends('2026-10-01', '2026-10-10');

        $this->assertSame('day', $trends['granularity']);
        $this->assertCount(10, $trends['xAxisData']);
        $this->assertSame(1, $this->addedIn('2026-10-05', '2026-10-01', '2026-10-10', function () {
            $this->guestCreatedAt('2026-10-05');
        }));
    }
}
