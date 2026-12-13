<?php

namespace Tests\Feature;

use App\Models\CustomDeclaration;
use App\Models\DeclarationHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private function make(string $number, string $type = '220', string $status = 'عمان', array $extra = []): CustomDeclaration
    {
        return CustomDeclaration::create(array_merge([
            'declaration_number' => $number,
            'declaration_type'   => $type,
            'year'               => 2025,
            'status'             => $status,
        ], $extra));
    }

    private function report(array $query)
    {
        return $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/reports?' . http_build_query($query));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/reports')->assertRedirect('/');
    }

    public function test_non_admin_is_forbidden(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get('/reports')
            ->assertForbidden();
    }

    public function test_sidebar_link_is_shown_only_to_admins(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get('/analytics')->assertDontSee(route('reports.index'));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get('/analytics')->assertSee(route('reports.index'));
    }

    public function test_form_shows_without_a_report(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get('/reports')
            ->assertOk()
            ->assertViewHas('report', null)
            ->assertSee('مولّد التقارير');
    }

    public function test_list_applies_filters_and_excludes_archived_by_default(): void
    {
        $this->make('1', '220', 'عمان');
        $this->make('2', '224', 'عمان');
        $this->make('3', '220', 'عمان التاجر');
        $this->make('4', '220', 'عمان')->delete();

        $report = $this->report(['type' => 'list', 'types' => ['220'], 'statuses' => ['عمان']])
            ->assertOk()->viewData('report');

        $this->assertSame(1, $report['total']);
        $this->assertSame('1', $report['rows']->first()->declaration_number);

        $withArchived = $this->report(['type' => 'list', 'types' => ['220'], 'statuses' => ['عمان'], 'include_archived' => 1])
            ->viewData('report');
        $this->assertSame(2, $withArchived['total']);
    }

    public function test_list_filters_by_date_range(): void
    {
        $this->make('old', extra: ['created_at' => '2025-01-10 10:00:00']);
        $this->make('new', extra: ['created_at' => '2025-03-10 10:00:00']);

        $report = $this->report(['type' => 'list', 'date_from' => '2025-03-01', 'date_to' => '2025-03-31'])
            ->viewData('report');

        $this->assertSame(['new'], $report['rows']->pluck('declaration_number')->all());
    }

    public function test_empty_list_shows_message(): void
    {
        $this->report(['type' => 'list'])->assertOk()->assertSee('لا توجد بيانات تطابق إعدادات التقرير');
    }

    public function test_summary_counts_by_status_and_center(): void
    {
        $this->make('1', '220', 'عمان');
        $this->make('2', '220', 'عمان');
        $this->make('3', '224', 'عمان');
        $this->make('4', '224', 'عمان التاجر');

        $report = $this->report(['type' => 'summary'])->assertOk()->viewData('report');

        $this->assertSame(4, $report['total']);
        $this->assertSame(3, $report['byStatus']['عمان']);
        $this->assertSame(1, $report['byStatus']['عمان التاجر']);
        $this->assertSame(2, $report['byType']['220']);
        $this->assertSame(1, $report['matrix']['عمان']['224']);
    }

    public function test_daily_activity_counts_additions_changes_and_archives(): void
    {
        Carbon::setTestNow('2025-05-20 12:00:00');

        $user = User::factory()->create();
        $a = $this->make('1', extra: ['created_at' => '2025-05-01 09:00:00']);
        $b = $this->make('2', extra: ['created_at' => '2025-05-02 09:00:00']);

        // Initial entries (not changes), then one change on May 3
        DeclarationHistory::create(['declaration_id' => $a->id, 'user_id' => $user->id, 'action' => 'عمان', 'created_at' => '2025-05-01 09:00:00']);
        DeclarationHistory::create(['declaration_id' => $b->id, 'user_id' => $user->id, 'action' => 'عمان', 'created_at' => '2025-05-02 09:00:00']);
        DeclarationHistory::create(['declaration_id' => $a->id, 'user_id' => $user->id, 'action' => 'عمان التاجر', 'created_at' => '2025-05-03 09:00:00']);

        $b->deleted_at = '2025-05-03 15:00:00';
        $b->save();

        $report = $this->report(['type' => 'activity', 'date_from' => '2025-05-01', 'date_to' => '2025-05-04', 'group_by' => 'day'])
            ->assertOk()->viewData('report');

        $this->assertCount(4, $report['rows']);
        $this->assertSame(['added' => 1, 'changed' => 0, 'archived' => 0], $report['rows']['2025-05-01']);
        $this->assertSame(['added' => 0, 'changed' => 1, 'archived' => 1], $report['rows']['2025-05-03']);
        $this->assertSame(['added' => 0, 'changed' => 0, 'archived' => 0], $report['rows']['2025-05-04']);
        $this->assertSame(['added' => 2, 'changed' => 1, 'archived' => 1], $report['totals']);
    }

    public function test_monthly_activity_defaults_to_current_month(): void
    {
        Carbon::setTestNow('2025-05-20 12:00:00');
        $this->make('1', extra: ['created_at' => '2025-05-05 09:00:00']);
        $this->make('2', extra: ['created_at' => '2025-04-05 09:00:00']);

        $report = $this->report(['type' => 'activity', 'group_by' => 'month'])->viewData('report');

        $this->assertSame(['2025-05'], array_keys($report['rows']));
        $this->assertSame(1, $report['totals']['added']);
    }

    public function test_end_date_before_start_date_is_rejected(): void
    {
        $this->report(['type' => 'list', 'date_from' => '2025-05-10', 'date_to' => '2025-05-01'])
            ->assertRedirect(route('reports.index'))
            ->assertSessionHasErrors('date_to');
    }

    public function test_daily_activity_range_is_limited_to_a_year(): void
    {
        $this->report(['type' => 'activity', 'group_by' => 'day', 'date_from' => '2023-01-01', 'date_to' => '2025-01-01'])
            ->assertSessionHasErrors('date_to');
    }
}
