<div class="table-responsive">
    <table class="table table-bordered table-striped table-sm text-center">
        <thead class="table-success">
            <tr>
                <th>{{ $report['groupBy'] === 'month' ? 'الشهر' : 'اليوم' }}</th>
                <th>بيانات مضافة</th>
                <th>تغييرات الحالة</th>
                <th>بيانات مؤرشفة</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['rows'] as $period => $counts)
                <tr @class(['text-muted' => ! array_sum($counts)])>
                    <td>
                        {{ $report['groupBy'] === 'month'
                            ? \Carbon\Carbon::createFromFormat('Y-m', $period)->format('m/Y')
                            : \Carbon\Carbon::parse($period)->format('d/m/Y') }}
                    </td>
                    <td>{{ number_format($counts['added']) }}</td>
                    <td>{{ number_format($counts['changed']) }}</td>
                    <td>{{ number_format($counts['archived']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot class="table-light fw-bold">
            <tr>
                <td>المجموع</td>
                <td>{{ number_format($report['totals']['added']) }}</td>
                <td>{{ number_format($report['totals']['changed']) }}</td>
                <td>{{ number_format($report['totals']['archived']) }}</td>
            </tr>
        </tfoot>
    </table>
</div>
<p class="small text-muted mb-0">
    تغييرات الحالة لا تشمل الحالة الأولى عند إضافة البيان. البيانات المؤرشفة تُحسب حسب تاريخ أرشفتها.
</p>
