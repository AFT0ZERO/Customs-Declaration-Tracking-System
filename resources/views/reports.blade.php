@extends('master')

@section('title', 'التقارير')

@php
    // Form values: the submitted report, or the input flashed back after a validation error
    $val = fn (string $key, $default = null) => $input[$key] ?? old($key, $default);
    $checked = fn (string $key, $value) => in_array((string) $value, array_map('strval', (array) $val($key, [])), true);

    $type      = $val('type', 'list');
    $dateField = $val('date_field', 'created_at');
    $groupBy   = $val('group_by', 'day');

    $describe = fn (array $values) => $values ? implode('، ', $values) : 'الكل';
@endphp

@section('content')
    <div class="main-content">
        <div class="container mt-5">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center mb-4 no-print">
                <h1 class="text-center text-sm-start mb-3 mb-sm-0">مولّد التقارير</h1>
                <a href="{{ route('dashboard') }}" class="btn btn-success">العودة للرئيسية</a>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger no-print">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Report form -->
            <form method="GET" action="{{ route('reports.index') }}" class="card shadow-sm border-0 mb-4 no-print" id="reportForm">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="bi bi-file-earmark-text me-2"></i>إعدادات التقرير</h5>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="type" class="form-label fw-bold">نوع التقرير</label>
                            <select name="type" id="type" class="form-select">
                                @foreach ($reportTypes as $key => $label)
                                    <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4" data-for="list summary">
                            <label for="date_field" class="form-label fw-bold">الفترة حسب</label>
                            <select name="date_field" id="date_field" class="form-select">
                                <option value="created_at" @selected($dateField === 'created_at')>تاريخ الإضافة</option>
                                <option value="updated_at" @selected($dateField === 'updated_at')>تاريخ آخر تعديل</option>
                            </select>
                        </div>

                        <div class="col-md-4" data-for="activity">
                            <label for="group_by" class="form-label fw-bold">التجميع</label>
                            <select name="group_by" id="group_by" class="form-select">
                                <option value="day" @selected($groupBy === 'day')>يومي</option>
                                <option value="month" @selected($groupBy === 'month')>شهري</option>
                            </select>
                        </div>

                        <div class="col-md-2">
                            <label for="date_from" class="form-label fw-bold">من تاريخ</label>
                            <input type="date" name="date_from" id="date_from" class="form-control" value="{{ $val('date_from') }}">
                        </div>
                        <div class="col-md-2">
                            <label for="date_to" class="form-label fw-bold">إلى تاريخ</label>
                            <input type="date" name="date_to" id="date_to" class="form-control" value="{{ $val('date_to') }}">
                        </div>
                    </div>

                    <small class="text-muted d-block mt-1" data-for="list summary">اترك التاريخين فارغين لتشمل كل الفترات.</small>
                    <small class="text-muted d-block mt-1" data-for="activity">بدون تاريخ: من بداية الشهر الحالي حتى اليوم.</small>

                    <hr>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="fw-bold mb-1">الحالة</div>
                            @foreach ($statuses as $i => $status)
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" name="statuses[]" id="status{{ $i }}"
                                        value="{{ $status }}" @checked($checked('statuses', $status))>
                                    <label class="form-check-label" for="status{{ $i }}">{{ $status }}</label>
                                </div>
                            @endforeach
                        </div>
                        <div class="col-md-3">
                            <div class="fw-bold mb-1">مركز البيان</div>
                            @foreach ($types as $i => $declarationType)
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" name="types[]" id="dtype{{ $i }}"
                                        value="{{ $declarationType }}" @checked($checked('types', $declarationType))>
                                    <label class="form-check-label" for="dtype{{ $i }}">{{ $declarationType }}</label>
                                </div>
                            @endforeach
                        </div>
                        <div class="col-md-3">
                            <div class="fw-bold mb-1">السنة</div>
                            @foreach ($availableYears as $year)
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="checkbox" name="years[]" id="year{{ $year }}"
                                        value="{{ $year }}" @checked($checked('years', $year))>
                                    <label class="form-check-label" for="year{{ $year }}">{{ $year }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <small class="text-muted d-block mt-1">بدون اختيار = الكل.</small>

                    <div class="form-check mt-3" data-for="list summary">
                        <input class="form-check-input" type="checkbox" name="include_archived" id="include_archived" value="1"
                            @checked($val('include_archived'))>
                        <label class="form-check-label" for="include_archived">تضمين البيانات المؤرشفة</label>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-success"><i class="bi bi-gear"></i> إنشاء التقرير</button>
                        <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary">إعادة تعيين</a>
                    </div>
                </div>
            </form>

            @if ($report)
                <!-- Report -->
                <div class="card shadow-sm border-0 report">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div>
                                <h2 class="h4 mb-1">{{ $reportTypes[$input['type']] }}</h2>
                                <div class="small text-muted">
                                    @if (! empty($input['date_from']) || ! empty($input['date_to']))
                                        الفترة: {{ $input['date_from'] ?? '…' }} — {{ $input['date_to'] ?? '…' }}
                                        @if ($input['type'] !== 'activity')
                                            ({{ ($input['date_field'] ?? 'created_at') === 'updated_at' ? 'حسب آخر تعديل' : 'حسب تاريخ الإضافة' }})
                                        @endif
                                    @else
                                        الفترة: كل الفترات
                                    @endif
                                    <br>
                                    الحالة: {{ $describe($input['statuses'] ?? []) }}
                                    · المركز: {{ $describe($input['types'] ?? []) }}
                                    · السنة: {{ $describe($input['years'] ?? []) }}
                                    @if ($input['type'] !== 'activity')
                                        · {{ ! empty($input['include_archived']) ? 'يشمل المؤرشفة' : 'بدون المؤرشفة' }}
                                    @endif
                                    <br>
                                    أُنشئ في {{ now()->format('d/m/Y H:i') }} بواسطة {{ auth()->user()->name }}
                                </div>
                            </div>
                            <button type="button" class="btn btn-primary no-print" onclick="window.print()">
                                <i class="bi bi-printer"></i> طباعة / حفظ PDF
                            </button>
                        </div>

                        @if ($input['type'] === 'list')
                            @include('reports.list')
                        @elseif ($input['type'] === 'summary')
                            @include('reports.summary')
                        @else
                            @include('reports.activity')
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    <style>
        @media print {
            #sidebar, #sidebarToggle, .no-print { display: none !important; }
            .content { margin-right: 0 !important; }
            .main-content, .container { padding: 0 !important; margin: 0 !important; max-width: 100% !important; }
            .report { box-shadow: none !important; }
            .report .card-body { padding: 0; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
            body { font-size: 12px; }
        }
        @page { size: A4; margin: 12mm; }
    </style>

    <script>
        // Show only the options that apply to the chosen report type
        (function () {
            const typeSelect = document.getElementById('type');
            const toggle = () => {
                document.querySelectorAll('#reportForm [data-for]').forEach(el => {
                    const show = el.dataset.for.split(' ').includes(typeSelect.value);
                    el.style.display = show ? '' : 'none';
                    el.querySelectorAll('input, select').forEach(input => input.disabled = !show);
                });
            };
            typeSelect.addEventListener('change', toggle);
            toggle();
        })();
    </script>
@endsection
