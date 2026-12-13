@if ($report['truncated'])
    <div class="alert alert-warning py-2">
        يطابق {{ number_format($report['total']) }} بياناً، ويُعرض أول {{ number_format($listLimit) }} فقط. ضيّق الفلاتر لعرض الكل.
    </div>
@endif

<p class="fw-bold mb-2">العدد: {{ number_format($report['total']) }}</p>

<div class="table-responsive">
    <table class="table table-bordered table-striped table-sm text-center align-middle">
        <thead class="table-success">
            <tr>
                <th>#</th>
                <th>رقم البيان</th>
                <th>مركز البيان</th>
                <th>سنة</th>
                <th>الحالة</th>
                <th>تاريخ الإضافة</th>
                <th>آخر تعديل</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($report['rows'] as $row)
                <tr @class(['table-secondary' => $row->trashed()])>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $row->declaration_number }}</td>
                    <td>{{ $row->declaration_type }}</td>
                    <td>{{ $row->year }}</td>
                    <td>
                        {{ $row->status }}
                        @if ($row->trashed())
                            <span class="badge bg-secondary">مؤرشف</span>
                        @endif
                    </td>
                    <td>{{ $row->created_at->format('d/m/Y') }}</td>
                    <td>{{ $row->updated_at->format('d/m/Y') }}</td>
                </tr>
            @empty
                @include('reports.empty', ['colspan' => 7])
            @endforelse
        </tbody>
    </table>
</div>
