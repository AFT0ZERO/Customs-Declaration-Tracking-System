@extends('master')

@section('title', 'الصفحة الرئيسية')

@section('content')
    @php
        // Status → badge tone (design system StatusBadge)
        $statusTone = function ($status) {
            $status = (string) $status;
            if (str_contains($status, 'التاجر')) return 'status-done';
            if (str_contains($status, 'الارشيف')) return '';
            if (str_contains($status, 'غذاء') || str_contains($status, 'الفحص')) return 'status-waiting';
            return 'status-progress';
        };
    @endphp
    <div class="main-content">
        <div class="container">
            <!-- Header Section -->
            <header class="page-header">
                <div>
                    <h1>حركة البيانات الجمركية</h1>
                    <p class="page-subtitle">مرحباً، {{ Auth::user()->name }} · متابعة حالة البيانات الجمركية وتحديثها</p>
                </div>
                <div class="page-actions">
                    <button class="btn btn-warning" id="massEditBtn" data-bs-toggle="modal"
                        data-bs-target="#massEditModal" style="display: none;">
                        <i class="bi bi-pencil-square"></i> تعديل المحدد
                    </button>
                    <button class="btn btn-success" data-bs-toggle="modal"
                        data-bs-target="#addDeclarationModal">
                        <i class="bi bi-plus-lg"></i> إضافة بيانات
                    </button>
                </div>
            </header>

            <div class="mb-4">
                @include('partials.search-tags', ['action' => route('dashboard'), 'searchValue' => request('search')])
            </div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert" id="alert-show">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if(session('bulk_skipped'))
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    تم تجاهل {{ count(session('bulk_skipped')) }} بيان لأنها موجودة مسبقاً بنفس المركز والسنة:
                    <span class="fw-bold" dir="ltr">{{ implode('، ', session('bulk_skipped')) }}</span>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" id="alert-show">
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>

                </div>
            @endif
            @if($todayOnly)
                <div class="alert alert-info">
                    <i class="bi bi-calendar-day"></i>
                    <span>يتم عرض البيانات المضافة أو المعدلة اليوم فقط (<bdi class="num">{{ now()->format('d/m/Y') }}</bdi>) — استخدم البحث أو الفلاتر لعرض جميع البيانات</span>
                </div>
            @endif
            <!-- Data Table -->
            <section class="panel">
                <div class="panel-head">
                    <h2>البيانات الجمركية</h2>
                    <span class="panel-meta">
                        @if(method_exists($declarations, 'total'))
                            عدد النتائج: <strong class="num">{{ $declarations->total() }}</strong>
                        @endif
                    </span>
                </div>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>
                                <input type="checkbox" id="selectAll" class="form-check-input">
                            </th>
                            <th>#</th>
                            <x-sortable-column label="رقم البيان" sort-key="declaration_number" />
                            <x-sortable-column label="مركز البيان" sort-key="declaration_type" />
                            <x-sortable-column label="سنة" sort-key="year" />
                            <x-sortable-column label="الحالة الحالية" sort-key="status" />
                            <x-sortable-column label="تاريخ الإضافة" sort-key="created_at" />
                            <x-sortable-column label="اخر تعديل" sort-key="updated_at" />
                            <th>العمليات</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($declarations as $declaration)
                            <tr>
                                <td>
                                    <input type="checkbox" class="form-check-input row-checkbox" value="{{ $declaration->id }}">
                                </td>
                                <td class="text-muted num">{{$loop->iteration}}</td>
                                <td class="fw-semibold"><bdi class="num">{{ $declaration->declaration_number }}</bdi></td>
                                <td><bdi class="num">{{ $declaration->declaration_type }}</bdi></td>
                                <td class="num">{{ $declaration->year }}</td>
                                <td><span class="status-badge {{ $statusTone($declaration->status) }}">{{ $declaration->status }}</span></td>
                                <td class="num text-muted">{{ $declaration->created_at->format('d/m/Y')}}</td>
                                <td class="num text-muted">{{ $declaration->updated_at->format('d/m/Y')}}</td>
                                 <td class="text-nowrap">
                                        <a href="{{ route('declaration.showHistory', $declaration->id) }}"
                                            class="btn btn-secondary" title="عرض حركات البيان" aria-label="عرض حركات البيان">
                                            <i class="bi bi-clock-history"></i>
                                        </a>
                                        <button class="btn btn-success" aria-label="تعديل على البيان" data-bs-toggle="modal" data-bs-target="#editStatusModal"
                                            data-id="{{ $declaration->id }}" data-status="{{ $declaration->status }}"
                                            data-number="{{ $declaration->declaration_number }}"
                                            data-type="{{ $declaration->declaration_type }}" data-year="{{ $declaration->year }}"
                                            data-description="{{ $declaration->description }}" title="تعديل على البيان ">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="empty-state">
                                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 13l3-8h12l3 8"/><path d="M3 13v6h18v-6h-5l-1.5 2h-5L8 13z"/></svg>
                                    @if($todayOnly)
                                        <div class="empty-state-title">لا توجد بيانات مضافة أو معدلة اليوم</div>
                                        <small>استخدم البحث أو الفلاتر لعرض البيانات السابقة</small>
                                    @else
                                        <div class="empty-state-title">لا يوجد بيانات مطابقة</div>
                                        <small>جرّب تعديل البحث أو الفلاتر</small>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            </section>

            <!-- Pagination -->
            <div class="d-flex justify-content-center mt-4">
                <div class="pagination-container">
                    {{ $declarations->links('pagination::bootstrap-4') }}
                </div>
            </div>

            <!-- Add Declarations Modal (one or many numbers) -->
            <div class="modal fade" id="addDeclarationModal" tabindex="-1" role="dialog"
                aria-labelledby="addDeclarationModalLabel" aria-hidden="true">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="addDeclarationModalLabel">إضافة بيانات</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <form action="{{ route('declaration.storeBulk') }}" method="POST" id="addDeclarationForm">
                                @csrf
                                <div class="form-group mb-3">
                                    <label for="addNumberInput">رقم البيان *</label>
                                    <div class="d-flex flex-wrap align-items-center gap-2 p-1 border rounded bg-white"
                                        id="addTagContainer" style="cursor: text; min-height: 42px;">
                                        <input type="text" id="addNumberInput" class="border-0 flex-grow-1 p-1"
                                            style="outline: none; min-width: 150px;" autocomplete="off"
                                            placeholder="رقم البيان... (افصل بمسافة أو الصق قائمة)">
                                    </div>
                                    <input type="hidden" name="declaration_numbers" id="addNumbersHidden"
                                        value="{{ old('declaration_numbers') }}">
                                    <div class="form-text">
                                        عدد البيانات: <span id="addCount" class="fw-bold">0</span>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="declaration_type">مركز البيان</label>
                                            <select name="declaration_type" id="declaration_type"
                                                class="form-control custom-select" required>
                                                @foreach (['220', '224', '900', '220-بوندد'] as $type)
                                                    <option value="{{ $type }}" @selected(old('declaration_type') === $type)>{{ $type }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="year">السنة</label>
                                            <select name="year" id="year" class="form-control custom-select" required>
                                                @foreach (['2026', '2025'] as $y)
                                                    <option value="{{ $y }}" @selected(old('year') == $y)>{{ $y }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group mb-3">
                                    <label for="status">الحالة</label>
                                    <select name="status" id="status" class="form-control custom-select" required>
                                        @foreach (['عمان لغايات الفحص', 'العقبة ساحة 4 غذاء', 'العقبة غذاء البلد', 'العقبة مكتب 4', 'العقبة الارشيف', 'عمان التاجر', 'عمان'] as $st)
                                            <option value="{{ $st }}" @selected(old('status') === $st)>{{ $st }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="form-group mb-3">
                                    <label for="description">وصف اضافي</label>
                                    <textarea id="description" name="description" class="form-control">{{ old('description') }}</textarea>
                                </div>
                                <button type="submit" class="btn btn-success w-100" id="addSubmitBtn">إضافة البيان</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Edit Declaration Modal -->
            <div class="modal fade" id="editStatusModal" tabindex="-1" role="dialog" aria-labelledby="editStatusModalLabel"
                aria-hidden="true">
                <div class="modal-dialog" role="document">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="editStatusModalLabel">تعديل الحالة</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <form action="{{ route('declaration.updateStatus', ':id') }}" method="POST"
                                id="updateStatusForm">
                                @csrf
                                @method('PUT')
                                <div class="form-group mb-3">
                                    <label for="edit-declaration-number">رقم البيان </label>
                                    <input type="text" name="editNumber" value="" id="edit-declaration-number"
                                        class="form-control">
                                </div>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="edit-declaration-type">مركز البيان </label>
                                            <select name="declaration_type" id="edit-declaration-type"
                                                class="form-control custom-select" required>
                                                <option value="220">220</option>
                                                <option value="224">224</option>
                                                <option value="900">900</option>
                                                <option value="220-بوندد">220-بوندد</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <div class="form-group mb-3">
                                            <label for="edit-year">السنة</label>
                                            <select name="year" id="edit-year" class="form-control custom-select" required>
                                                <option value="2026">2026</option>
                                                <option value="2025">2025</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group mb-3 ">
                                    <label for="edit-status">الحالة</label>
                                    <select name="status" id="edit-status" class="form-control custom-select" required>
                                        <option value="عمان لغايات الفحص">عمان لغايات الفحص</option>
                                        <option value="العقبة ساحة 4 غذاء">العقبة ساحة 4 غذاء</option>
                                        <option value="العقبة غذاء البلد">العقبة غذاء البلد</option>
                                        <option value="العقبة مكتب 4">العقبة مكتب 4</option>
                                        <option value="العقبة الارشيف">العقبة الارشيف</option>
                                        <option value="عمان التاجر">عمان التاجر</option>
                                        <option value="عمان">عمان</option>
                                    </select>
                                </div>
                                <div class="form-group mb-3">
                                    <label for="edit-description">وصف إضافي</label>
                                    <textarea name="editDescription" id="edit-description" class="form-control"></textarea>
                                </div>
                                <button type="submit" class="btn btn-success w-100">تعديل الحالة</button>
                            </form>
                        </div>

                    </div>
                    </div>
                </div>
            </div>

            <!-- Mass Edit Status Modal -->
            <div class="modal fade" id="massEditModal" tabindex="-1" aria-labelledby="massEditModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="massEditModalLabel">تعديل حالة البيانات المحددة</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <form action="{{ route('declaration.massUpdateStatus') }}" method="POST" id="massUpdateStatusForm">
                            <div class="modal-body">
                                @csrf
                                <div id="hiddenDeclarationIds"></div>
                                <div class="alert alert-info">
                                    سيتم تعديل الحالة لـ <span id="selectedCountDisplay" class="fw-bold fs-5">0</span> بيان.
                                </div>
                                <div class="form-group mb-3 ">
                                    <label for="mass-edit-status">الحالة</label>
                                    <select name="status" id="mass-edit-status" class="form-control custom-select" required>
                                        <option value="عمان لغايات الفحص">عمان لغايات الفحص</option>
                                        <option value="العقبة ساحة 4 غذاء">العقبة ساحة 4 غذاء</option>
                                        <option value="العقبة غذاء البلد">العقبة غذاء البلد</option>
                                        <option value="العقبة مكتب 4">العقبة مكتب 4</option>
                                        <option value="العقبة الارشيف">العقبة الارشيف</option>
                                        <option value="عمان التاجر">عمان التاجر</option>
                                        <option value="عمان">عمان</option>
                                    </select>
                                </div>
                                <div class="form-group mb-3">
                                    <label for="mass-edit-description">وصف إضافي</label>
                                    <textarea name="description" id="mass-edit-description" class="form-control"></textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">إلغاء</button>
                                <button type="submit" class="btn btn-success">تأكيد التعديل</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // ── Add declarations: tag input (one or many numbers) ──
            const addModal = document.getElementById('addDeclarationModal');
            const addForm = document.getElementById('addDeclarationForm');
            const addInput = document.getElementById('addNumberInput');
            const addHidden = document.getElementById('addNumbersHidden');
            const addContainer = document.getElementById('addTagContainer');
            const addCount = document.getElementById('addCount');
            const addSubmitBtn = document.getElementById('addSubmitBtn');
            let addTags = [];

            function syncAddTags() {
                addHidden.value = addTags.join(' ');
                addCount.textContent = addTags.length;
                addSubmitBtn.textContent = addTags.length > 1 ? 'إضافة ' + addTags.length + ' بيان' : 'إضافة البيان';

                addContainer.querySelectorAll('.badge').forEach(chip => chip.remove());
                addTags.forEach((tag, index) => {
                    const chip = document.createElement('div');
                    chip.className = 'badge rounded-pill bg-light text-dark border d-flex align-items-center gap-2 p-2 px-3';
                    chip.style.fontSize = '14px';
                    chip.style.fontWeight = 'normal';

                    const text = document.createElement('span');
                    text.textContent = tag;

                    const remove = document.createElement('span');
                    remove.style.cursor = 'pointer';
                    remove.style.fontSize = '18px';
                    remove.style.lineHeight = '1';
                    remove.innerHTML = '&times;';
                    remove.onclick = function () {
                        addTags.splice(index, 1);
                        syncAddTags();
                        addInput.focus();
                    };

                    chip.appendChild(text);
                    chip.appendChild(remove);
                    addContainer.insertBefore(chip, addInput);
                });
            }

            function addNumbersFrom(value) {
                value.split(/[\s,،]+/).map(t => t.trim()).filter(t => t !== '').forEach(t => {
                    if (!addTags.includes(t)) addTags.push(t);
                });
                syncAddTags();
            }

            addInput.addEventListener('keydown', function (e) {
                if (e.key === ' ' || e.key === ',') {
                    e.preventDefault();
                    addNumbersFrom(this.value);
                    this.value = '';
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    if (this.value.trim() !== '') {
                        addNumbersFrom(this.value);
                        this.value = '';
                    } else if (addTags.length > 0) {
                        // Empty box: move on to the next field (same flow as before)
                        document.getElementById('declaration_type').focus();
                    }
                } else if (e.key === 'Backspace' && this.value === '' && addTags.length > 0) {
                    addTags.pop();
                    syncAddTags();
                }
            });

            addInput.addEventListener('paste', function (e) {
                e.preventDefault();
                addNumbersFrom((e.clipboardData || window.clipboardData).getData('text'));
            });

            addInput.addEventListener('blur', function () {
                if (this.value.trim() !== '') {
                    addNumbersFrom(this.value);
                    this.value = '';
                }
            });

            addContainer.addEventListener('click', function (e) {
                if (e.target === addContainer) addInput.focus();
            });

            addForm.addEventListener('submit', function (e) {
                if (addInput.value.trim() !== '') {
                    addNumbersFrom(addInput.value);
                    addInput.value = '';
                }
                if (addTags.length === 0) {
                    e.preventDefault();
                    addInput.focus();
                    return;
                }
                addSubmitBtn.disabled = true;
            });

            addModal.addEventListener('shown.bs.modal', function () {
                addInput.focus();
            });

            // Restore numbers after a failed submit and reopen the modal
            if (addHidden.value.trim() !== '') {
                addNumbersFrom(addHidden.value);
            }
            @if ($errors->has('declaration_numbers') || $errors->has('declaration_type') || $errors->has('year') || $errors->has('status'))
                new bootstrap.Modal(addModal).show();
            @endif
        });

        document.addEventListener('DOMContentLoaded', function () {
            // Close success alert after 3 seconds
            setTimeout(function () {
                $('#alert-show').fadeOut('slow', function () {
                    $(this).remove();
                });
            }, 3000);

            // Set data to Edit Modal
            $('#editStatusModal').on('shown.bs.modal', function (event) {
                var button = $(event.relatedTarget);
                var declarationId = button.data('id');
                var declarationStatus = button.data('status');
                var declarationNumber = button.data('number');
                var declarationType = button.data('type');
                var declarationYear = button.data('year');
                var declarationDescription = button.data('description');
                var actionUrl = "{{ route('declaration.updateStatus', ':id') }}";
                actionUrl = actionUrl.replace(':id', declarationId);

                // Convert to string to ensure proper matching with select option values
                declarationType = String(declarationType || '').trim();
                declarationYear = String(declarationYear || '').trim();

                // Set form action and field values
                $('#updateStatusForm').attr('action', actionUrl);
                $('#edit-status').val(declarationStatus);
                $('#edit-declaration-number').val(declarationNumber);

                // Set select values - ensure they match option values exactly
                // Use setTimeout to ensure DOM is ready
                setTimeout(function () {
                    $('#edit-declaration-type').val(declarationType);
                    $('#edit-year').val(declarationYear);
                }, 10);

                // Set description if exists
                if (declarationDescription) {
                    $('#edit-description').val(declarationDescription);
                }
            });
        });

        document.addEventListener('DOMContentLoaded', function () {
            const form = document.querySelector('#addDeclarationModal form');
            const focusableElements = form.querySelectorAll('select, textarea, button');

            focusableElements.forEach((element, index) => {
                element.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' && !event.shiftKey) {
                        event.preventDefault();
                        const nextIndex = index + 1;

                        if (nextIndex < focusableElements.length) {
                            focusableElements[nextIndex].focus();
                        } else {
                            // Submit form when reaching last element
                            form.requestSubmit();
                        }
                    }
                });
            });
        });

        document.addEventListener('DOMContentLoaded', function () {
            const selectAllCheckbox = document.getElementById('selectAll');
            const rowCheckboxes = document.querySelectorAll('.row-checkbox');
            const massEditBtn = document.getElementById('massEditBtn');
            const massUpdateStatusForm = document.getElementById('massUpdateStatusForm');
            const hiddenDeclarationIdsContainer = document.getElementById('hiddenDeclarationIds');
            const selectedCountDisplay = document.getElementById('selectedCountDisplay');

            function updateMassEditButtonVisibility() {
                const checkedCount = document.querySelectorAll('.row-checkbox:checked').length;
                if (checkedCount > 0) {
                    massEditBtn.style.display = 'inline-flex';
                } else {
                    massEditBtn.style.display = 'none';
                }
            }

            if (selectAllCheckbox) {
                selectAllCheckbox.addEventListener('change', function () {
                    rowCheckboxes.forEach(checkbox => {
                        checkbox.checked = this.checked;
                    });
                    updateMassEditButtonVisibility();
                });
            }

            rowCheckboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function () {
                    const allChecked = Array.from(rowCheckboxes).every(c => c.checked);
                    const someChecked = Array.from(rowCheckboxes).some(c => c.checked);
                    
                    if (selectAllCheckbox) {
                        selectAllCheckbox.checked = allChecked;
                        selectAllCheckbox.indeterminate = someChecked && !allChecked;
                    }
                    
                    updateMassEditButtonVisibility();
                });
            });

            if (massUpdateStatusForm) {
                massUpdateStatusForm.addEventListener('submit', function (e) {
                    hiddenDeclarationIdsContainer.innerHTML = ''; // Clear previous
                    const checkedCheckboxes = document.querySelectorAll('.row-checkbox:checked');
                    
                    if (checkedCheckboxes.length === 0) {
                        e.preventDefault();
                        alert('يرجى تحديد بيان واحد على الأقل.');
                        return;
                    }

                    checkedCheckboxes.forEach(checkbox => {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'declaration_ids[]';
                        input.value = checkbox.value;
                        hiddenDeclarationIdsContainer.appendChild(input);
                    });
                });
            }

            // Update count before modal shows up
            const massEditModal = document.getElementById('massEditModal');
            if (massEditModal) {
                massEditModal.addEventListener('show.bs.modal', function () {
                    const checkedCount = document.querySelectorAll('.row-checkbox:checked').length;
                    selectedCountDisplay.textContent = checkedCount;
                });
            }
        });

    </script>

@endsection