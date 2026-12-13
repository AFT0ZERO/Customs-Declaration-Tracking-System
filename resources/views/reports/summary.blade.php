@if ($report['total'] === 0)
    <table class="table table-bordered"><tbody>@include('reports.empty', ['colspan' => 1])</tbody></table>
@else
    <p class="fw-bold mb-3">إجمالي البيانات: {{ number_format($report['total']) }}</p>

    <div class="row">
        <div class="col-md-6 mb-3">
            <h3 class="h6 fw-bold">حسب الحالة</h3>
            <table class="table table-bordered table-striped table-sm text-center">
                <thead class="table-success"><tr><th>الحالة</th><th>العدد</th><th>النسبة</th></tr></thead>
                <tbody>
                    @foreach ($report['byStatus'] as $status => $count)
                        <tr>
                            <td>{{ $status }}</td>
                            <td>{{ number_format($count) }}</td>
                            <td>{{ round($count / $report['total'] * 100, 1) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="col-md-6 mb-3">
            <h3 class="h6 fw-bold">حسب مركز البيان</h3>
            <table class="table table-bordered table-striped table-sm text-center">
                <thead class="table-success"><tr><th>المركز</th><th>العدد</th><th>النسبة</th></tr></thead>
                <tbody>
                    @foreach ($report['byType'] as $declarationType => $count)
                        <tr>
                            <td>{{ $declarationType }}</td>
                            <td>{{ number_format($count) }}</td>
                            <td>{{ round($count / $report['total'] * 100, 1) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <h3 class="h6 fw-bold">الحالة × المركز</h3>
    <div class="table-responsive">
        <table class="table table-bordered table-sm text-center">
            <thead class="table-success">
                <tr>
                    <th>الحالة</th>
                    @foreach ($report['byType'] as $declarationType => $count)
                        <th>{{ $declarationType }}</th>
                    @endforeach
                    <th>المجموع</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['byStatus'] as $status => $statusTotal)
                    <tr>
                        <td>{{ $status }}</td>
                        @foreach ($report['byType'] as $declarationType => $count)
                            <td>{{ number_format($report['matrix'][$status][$declarationType] ?? 0) }}</td>
                        @endforeach
                        <td class="fw-bold">{{ number_format($statusTotal) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="table-light fw-bold">
                <tr>
                    <td>المجموع</td>
                    @foreach ($report['byType'] as $count)
                        <td>{{ number_format($count) }}</td>
                    @endforeach
                    <td>{{ number_format($report['total']) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
@endif
