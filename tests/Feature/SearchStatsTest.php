<?php

namespace Tests\Feature;

use App\Models\CustomDeclaration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchStatsTest extends TestCase
{
    use RefreshDatabase;

    private function make(string $number, string $type = '220', int $year = 2025, string $status = 'عمان'): CustomDeclaration
    {
        return CustomDeclaration::create([
            'declaration_number' => $number,
            'declaration_type'   => $type,
            'year'               => $year,
            'status'             => $status,
        ]);
    }

    public function test_no_stats_without_search(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertViewHas('searchStats', null);
    }

    public function test_counts_input_output_and_not_found(): void
    {
        $this->make('1001');
        $this->make('1001', '224'); // same number, other center → 2 results for 1 input
        $this->make('1002');

        $this->actingAs(User::factory()->create())
            ->get('/dashboard?search=' . urlencode('1001 1002 9999 1002'))
            ->assertViewHas('searchStats', [
                'input'     => 3,
                'output'    => 3,
                'not_found' => ['9999'],
            ])
            ->assertSee('أرقام البحث');
    }

    public function test_not_found_respects_filters(): void
    {
        $this->make('1001', '220');
        $this->make('1002', '224');

        $this->actingAs(User::factory()->create())
            ->get('/dashboard?search=' . urlencode('1001 1002') . '&types[]=220')
            ->assertViewHas('searchStats', fn ($s) => $s['output'] === 1 && $s['not_found'] === ['1002']);
    }

    public function test_numbers_on_later_pages_are_not_reported_missing(): void
    {
        // 51 matching rows → result spans 2 pages (50 per page)
        foreach (range(1, 51) as $i) {
            $this->make('5000', '220', 1950 + $i);
        }
        $this->make('7777', '220', 2025);
        // sort so that 7777 falls on page 2
        $url = '/dashboard?search=' . urlencode('5000 7777') . '&sort=declaration_number&direction=asc';

        $this->actingAs(User::factory()->create())->get($url)
            ->assertViewHas('searchStats', fn ($s) => $s['output'] === 52 && $s['not_found'] === []);
    }

    public function test_long_numbers_are_reported_as_typed(): void
    {
        $long = '12345678901234567' . '0102030'; // normalises to "123"
        $this->make('123');

        $this->actingAs(User::factory()->create())
            ->get('/dashboard?search=' . urlencode($long . ' 55555'))
            ->assertViewHas('searchStats', fn ($s) => $s['input'] === 2 && $s['not_found'] === ['55555']);
    }

    public function test_restore_page_uses_archived_records(): void
    {
        $this->make('1001')->delete();
        $this->make('1002'); // active, so "not found" in the archive

        $this->actingAs(User::factory()->create())
            ->get('/declaration/restore?search=' . urlencode('1001 1002'))
            ->assertViewHas('searchStats', fn ($s) => $s['output'] === 1 && $s['not_found'] === ['1002']);
    }
}
