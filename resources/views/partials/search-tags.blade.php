<form method="GET" action="{{ $action }}" class="mt-3 mt-sm-0 w-100" id="searchForm">
    <!-- Main Search Bar -->
    <div class="d-flex gap-2 w-100 flex-column flex-sm-row">
        <div class="d-flex flex-wrap align-items-center gap-2 p-1 border rounded bg-white w-100" id="tagInputContainer">
            <!-- tags will be injected here via JS -->
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#56605a" stroke-width="1.8" stroke-linecap="round" aria-hidden="true" class="flex-shrink-0 mx-1"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input type="text" id="tagInput" class="border-0 flex-grow-1 p-1" style="outline: none; min-width: 150px;"
                aria-label="بحث برقم البيان" placeholder="ابحث برقم البيان... (افصل بمسافة أو الصق قائمة)">
        </div>

        <input type="hidden" name="search" id="hiddenSearchInput" value="{{ $searchValue ?? request('search') }}">
        <input type="hidden" name="sort" value="{{ request('sort', 'created_at') }}">
        <input type="hidden" name="direction" value="{{ request('direction', 'desc') }}">

        <div class="d-flex gap-2 flex-shrink-0">
            <button type="submit" class="btn btn-success" title="بحث">
                <i class="bi bi-search"></i> بحث
            </button>
            <button type="button" class="btn btn-danger btn-icon" id="clearTagsBtn" title="مسح الكل" aria-label="مسح الكل">
                <i class="bi bi-trash"></i>
            </button>
            <button type="button" class="btn btn-secondary btn-icon" aria-label="فلترة متقدمة" data-bs-toggle="collapse"
                data-bs-target="#advancedFilters"
                aria-expanded="{{ !empty($filters) && (count(array_filter($filters)) > 0) ? 'true' : 'false' }}"
                aria-controls="advancedFilters" title="فلترة متقدمة">
                <i class="bi bi-funnel"></i>
            </button>
        </div>
    </div>

    <!-- Search summary: numbers searched (input) vs. records found (output) -->
    @if (!empty($searchStats))
        <div class="d-flex flex-wrap align-items-center gap-2 mt-2 small">
            <span class="badge bg-secondary-subtle text-dark border px-3 py-2">
                <i class="bi bi-input-cursor-text"></i> أرقام البحث: <strong>{{ $searchStats['input'] }}</strong>
            </span>
            <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                <i class="bi bi-check2-circle"></i> النتائج: <strong>{{ $searchStats['output'] }}</strong>
            </span>
            <span class="badge {{ count($searchStats['not_found']) ? 'bg-danger-subtle text-danger border-danger-subtle' : 'bg-light text-muted' }} border px-3 py-2"
                @if (count($searchStats['not_found'])) title="{{ implode(' ', $searchStats['not_found']) }}" @endif>
                <i class="bi bi-x-circle"></i> غير موجود: <strong>{{ count($searchStats['not_found']) }}</strong>
            </span>
            @if (count($searchStats['not_found']))
                <button type="button" class="btn btn-sm btn-link text-danger p-0" id="copyNotFoundBtn"
                    data-numbers="{{ implode("\n", $searchStats['not_found']) }}">
                    <i class="bi bi-clipboard"></i> نسخ غير الموجود
                </button>
            @endif
        </div>
    @endif

    <!-- Advanced Filters Collapse -->
    @php
        $hasActiveFilters = isset($filters) && count(array_filter($filters)) > 0;
    @endphp
    <div class="collapse mt-3 {{ $hasActiveFilters ? 'show' : '' }}" id="advancedFilters">
        <div class="card card-body bg-light border-0 shadow-sm">
            <div class="row g-3">

                <!-- Status Filter -->
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-bold small text-muted mb-2">الحالة الحالية</label>
                    @php
                        $selectedStatuses = request('statuses', []);
                        $availableStatuses = [
                            'عمان لغايات الفحص',
                            'العقبة ساحة 4 غذاء',
                            'العقبة غذاء البلد',
                            'العقبة مكتب 4',
                            'العقبة الارشيف',
                            'عمان التاجر',
                            'عمان'
                        ];
                    @endphp
                    <div class="border rounded p-2 bg-white" style="max-height: 140px; overflow-y: auto;">
                        @foreach($availableStatuses as $status)
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" name="statuses[]" value="{{ $status }}"
                                    id="status_{{ $loop->index }}" {{ in_array($status, $selectedStatuses) ? 'checked' : '' }}>
                                <label class="form-check-label small" for="status_{{ $loop->index }}">
                                    {{ $status }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Declaration Type (Center) Filter -->
                <div class="col-md-6 col-lg-3">
                    <label class="form-label fw-bold small text-muted mb-2">مركز البيان</label>
                    @php
                        $selectedTypes = request('types', []);
                        $availableTypes = [
                            '220',
                            '224',
                            '900',
                            '220-بوندد',
                        ];
                    @endphp
                    <div class="border rounded p-2 bg-white" style="max-height: 140px; overflow-y: auto;">
                        @foreach($availableTypes as $type)
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" name="types[]" value="{{ $type }}"
                                    id="type_{{ $loop->index }}" {{ in_array($type, $selectedTypes) ? 'checked' : '' }}>
                                <label class="form-check-label small" for="type_{{ $loop->index }}">
                                    {{ $type }}
                                </label>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Year Filter -->
                <div class="col-md-6 col-lg-2">
                    <label class="form-label fw-bold small text-muted mb-2">السنة</label>
                    @php
                        $selectedYears = array_map('strval', (array) request('years', []));
                    @endphp
                    <div class="border rounded p-2 bg-white" style="max-height: 140px; overflow-y: auto;">
                        @forelse($availableYears ?? [] as $year)
                            <div class="form-check mb-1">
                                <input class="form-check-input" type="checkbox" name="years[]" value="{{ $year }}"
                                    id="year_{{ $loop->index }}" {{ in_array((string) $year, $selectedYears, true) ? 'checked' : '' }}>
                                <label class="form-check-label small" for="year_{{ $loop->index }}">
                                    {{ $year }}
                                </label>
                            </div>
                        @empty
                            <span class="small text-muted">لا توجد سنوات</span>
                        @endforelse
                    </div>
                </div>

                <!-- Date Range Filters -->
                <div class="col-md-6 col-lg-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-bold small text-muted">تاريخ الإضافة</label>
                            <div class="input-group">
                                <span class="input-group-text">من</span>
                                <input type="text" name="created_from" class="form-control js-date-filter" placeholder="dd-mm-yy" autocomplete="off"
                                    value="{{ request('created_from') }}">
                                <span class="input-group-text">إلى</span>
                                <input type="text" name="created_to" class="form-control js-date-filter" placeholder="dd-mm-yy" autocomplete="off"
                                    value="{{ request('created_to') }}">
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-bold small text-muted">تاريخ التعديل</label>
                            <div class="input-group">
                                <span class="input-group-text">من</span>
                                <input type="text" name="updated_from" class="form-control js-date-filter" placeholder="dd-mm-yy" autocomplete="off"
                                    value="{{ request('updated_from') }}">
                                <span class="input-group-text">إلى</span>
                                <input type="text" name="updated_to" class="form-control js-date-filter" placeholder="dd-mm-yy" autocomplete="off"
                                    value="{{ request('updated_to') }}">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 d-flex justify-content-end gap-2 mt-3">
                    <a href="{{ $action }}" class="btn btn-outline-secondary">
                        <i class="bi bi-x-circle"></i> مسح الفلاتر
                    </a>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-circle"></i> تطبيق الفلترة
                    </button>
                </div>

            </div>
        </div>
    </div>
</form>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/l10n/ar.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Date filters: display as dd-mm-yy, submit as Y-m-d (what the backend expects)
        flatpickr('.js-date-filter', {
            locale: 'ar',
            dateFormat: 'Y-m-d',
            altInput: true,
            altFormat: 'd-m-y',
            allowInput: true,
        });

        const tagInput = document.getElementById('tagInput');
        const hiddenSearchInput = document.getElementById('hiddenSearchInput');
        const tagInputContainer = document.getElementById('tagInputContainer');
        const searchForm = document.getElementById('searchForm');

        // Searched numbers with no match (computed server-side across all pages + filters)
        const notFoundNumbers = @json($searchStats['not_found'] ?? []);

        let tags = [];

        const copyNotFoundBtn = document.getElementById('copyNotFoundBtn');
        if (copyNotFoundBtn) {
            copyNotFoundBtn.addEventListener('click', function () {
                navigator.clipboard.writeText(this.dataset.numbers).then(() => {
                    const original = this.innerHTML;
                    this.innerHTML = '<i class="bi bi-check2"></i> تم النسخ';
                    setTimeout(() => { this.innerHTML = original; }, 1500);
                });
            });
        }

        function renderTags() {
            // remove existing chips but keep the input
            tagInputContainer.querySelectorAll('.badge').forEach(chip => chip.remove());

            tags.forEach((tag, index) => {
                const chip = document.createElement('div');
                // Using Bootstrap badge classes
                chip.className = 'badge rounded-pill bg-light text-dark d-flex align-items-center gap-2 p-2 px-3';
                chip.style.fontSize = '14px';
                chip.style.fontWeight = 'normal';

                if (notFoundNumbers.includes(tag)) {
                    chip.classList.remove('bg-light', 'text-dark');
                    chip.classList.add('bg-danger', 'text-white');
                    chip.title = 'لا توجد نتائج';
                }

                const textSpan = document.createElement('span');
                textSpan.textContent = tag;

                const removeBtn = document.createElement('span');
                removeBtn.className = 'ms-1 cursor-pointer';
                removeBtn.style.cursor = 'pointer';
                removeBtn.style.fontSize = '18px';
                removeBtn.style.lineHeight = '1';
                removeBtn.innerHTML = '&times;';
                removeBtn.onclick = function () {
                    tags.splice(index, 1);
                    updateHiddenInput();
                    renderTags();
                }

                chip.appendChild(textSpan);
                chip.appendChild(removeBtn);

                tagInputContainer.insertBefore(chip, tagInput);
            });
        }

        function updateHiddenInput() {
            hiddenSearchInput.value = tags.join(' ');
        }

        function addTagsFromInput(value) {
            const newTags = value.split(/[\s,]+/).filter(t => t.trim() !== '');
            if (newTags.length > 0) {
                newTags.forEach(t => {
                    if (!tags.includes(t)) {
                        tags.push(t);
                    }
                });
                updateHiddenInput();
                renderTags();
            }
        }

        function clearAllTags() {
            tags = [];
            updateHiddenInput();
            renderTags();
            tagInput.value = '';
        }

        // Initialize from hidden input
        if (hiddenSearchInput.value.trim() !== '') {
            addTagsFromInput(hiddenSearchInput.value);
        }

        // Event listener for clear all button
        document.getElementById('clearTagsBtn').addEventListener('click', clearAllTags);

        // Events
        tagInput.addEventListener('keydown', function (e) {
            if (e.key === ' ') {
                e.preventDefault();
                addTagsFromInput(this.value);
                this.value = '';
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (this.value.trim() !== '') {
                    addTagsFromInput(this.value);
                    this.value = '';
                }
                searchForm.submit();
            } else if (e.key === 'Backspace' && this.value === '' && tags.length > 0) {
                tags.pop();
                updateHiddenInput();
                renderTags();
            }
        });

        tagInput.addEventListener('paste', function (e) {
            e.preventDefault();
            const pasteData = (e.clipboardData || window.clipboardData).getData('text');
            addTagsFromInput(pasteData);
        });

        searchForm.addEventListener('submit', function (e) {
            if (tagInput.value.trim() !== '') {
                addTagsFromInput(tagInput.value);
                tagInput.value = '';
            }
        });

        tagInputContainer.addEventListener('click', function (e) {
            if (e.target === tagInputContainer) {
                tagInput.focus();
            }
        });
    });
</script>