@extends('master')

@section('title', 'مراجعة الفواتير')

@section('content')
    <div class="main-content">
        <div class="container mt-5">
            <div class="page-header">
                <div>
                    <h1>مراجعة قبل الختم ({{ $items->count() }} فاتورة)</h1>
                    <p class="page-subtitle">يمكنك تعديل أي اسم أو مرجع قبل التنزيل. الفاتورة التي يبقى حقلاها فارغين أو المحددة "استثناء" لن تُضاف إلى الملف المضغوط.</p>
                </div>
                <a href="{{ route('stamper.index') }}" class="btn btn-outline-secondary">رجوع</a>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <span class="status-badge status-done">مطابقة: {{ $counts['ok'] ?? 0 }}</span>
                @isset($counts['multiple'])
                    <span class="status-badge status-waiting">أكثر من نتيجة: {{ $counts['multiple'] }}</span>
                @endisset
                @isset($counts['missing'])
                    <span class="status-badge status-danger">غير موجودة في الإكسل: {{ $counts['missing'] }}</span>
                @endisset
                @if ($stamped)
                    <span class="status-badge status-waiting">مختومة سابقاً (مستثناة): {{ $stamped }}</span>
                @endif
                @isset($counts['error'])
                    <span class="status-badge status-danger">خطأ في الملف: {{ $counts['error'] }}</span>
                @endisset
            </div>

            <div class="alert alert-danger" id="stamperError" role="alert" hidden></div>

            <form id="reviewForm" data-url="{{ route('stamper.download', $job) }}">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>رقم الفاتورة</th>
                                <th>البوليصة</th>
                                <th>الحالة</th>
                                <th style="min-width: 220px">اسم التاجر</th>
                                <th style="min-width: 130px">رقم المرجع</th>
                                <th>استثناء</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $index => $item)
                                <tr data-item="{{ $index }}">
                                    <td class="num">{{ $loop->iteration }}</td>
                                    <td title="{{ $item['original'] }}"><bdi class="num">{{ $item['invoice_no'] ?: $item['original'] }}</bdi></td>
                                    <td><bdi class="num">{{ $item['bl'] ?: '—' }}</bdi>
                                        @if ($item['group_size'] > 1)
                                            <div class="panel-meta">فاتورة {{ $item['position'] }} من {{ $item['group_size'] }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        @switch($item['status'])
                                            @case('ok')
                                                <span class="status-badge status-done">مطابقة</span>
                                                @break
                                            @case('multiple')
                                                <span class="status-badge status-waiting">أكثر من نتيجة</span>
                                                @break
                                            @case('missing')
                                                <span class="status-badge status-danger">غير موجودة</span>
                                                @break
                                            @default
                                                <span class="status-badge status-danger">{{ $item['error'] }}</span>
                                        @endswitch
                                        @if ($item['already_stamped'])
                                            <span class="status-badge status-waiting mt-1">مختومة سابقاً</span>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="text" class="form-control" data-field="merchant" maxlength="500"
                                            aria-label="اسم التاجر" value="{{ $item['merchant'] }}">
                                        @if ($item['status'] === 'multiple')
                                            <select class="form-select mt-1" data-pick aria-label="اختر النتيجة الصحيحة">
                                                @foreach ($item['matches'] as [$merchant, $reference])
                                                    <option data-merchant="{{ $merchant }}" data-reference="{{ $reference }}">{{ $merchant }} — {{ $reference }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </td>
                                    <td>
                                        <input type="text" class="form-control" data-field="reference" maxlength="200" dir="ltr"
                                            aria-label="رقم المرجع" value="{{ $item['reference'] }}">
                                    </td>
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input" data-field="skip"
                                            aria-label="استثناء" @checked($item['already_stamped'])>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 mt-4">
                    <button type="submit" value="pdf" class="btn btn-success">ختم وتنزيل PDF (ZIP)</button>
                    <button type="submit" value="jpg" class="btn btn-success">ختم وتنزيل JPG (ZIP)</button>
                    <span class="panel-meta" id="stamperProgress" role="status"></span>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('vendor/stamper/fflate.js') }}"></script>
    <script>
        (function () {
            const VENDOR = @json(asset('vendor/stamper'));
            const JPG_DPI = @json(config('stamper.jpg_dpi'));
            const JPG_QUALITY = @json(config('stamper.jpg_quality'));

            const form = document.getElementById('reviewForm');
            const buttons = form.querySelectorAll('button');
            const error = document.getElementById('stamperError');
            const progress = document.getElementById('stamperProgress');

            // Several matches: fill both fields from the chosen one
            form.querySelectorAll('[data-pick]').forEach(select => select.addEventListener('change', () => {
                const row = select.closest('[data-item]');
                const option = select.selectedOptions[0];
                row.querySelector('[data-field=merchant]').value = option.dataset.merchant;
                row.querySelector('[data-field=reference]').value = option.dataset.reference;
            }));

            async function stampedZip() {
                // Keyed by upload index, because the rows are sorted by bill of lading
                const items = Object.fromEntries([...form.querySelectorAll('[data-item]')].map(row => [row.dataset.item, {
                    merchant: row.querySelector('[data-field=merchant]').value,
                    reference: row.querySelector('[data-field=reference]').value,
                    skip: row.querySelector('[data-field=skip]').checked,
                }]));
                const response = await fetch(form.dataset.url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': @json(csrf_token()),
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ items }),
                });
                if (response.ok) return new Uint8Array(await response.arrayBuffer());

                const body = await response.json().catch(() => ({}));
                if (response.status === 401 || response.status === 419) throw new Error('انتهت الجلسة، حدّث الصفحة وسجّل الدخول من جديد');
                if (response.status === 404) throw new Error('انتهت صلاحية هذه الفواتير، ارفعها من جديد');
                throw new Error(response.status === 422 && body.message ? body.message : 'حدث خطأ أثناء الختم، حاول مرة أخرى');
            }

            // Replace every PDF in the ZIP with one JPG per page
            async function toJpgZip(zip) {
                const pdfjs = await import(`${VENDOR}/pdf.min.js`);
                pdfjs.GlobalWorkerOptions.workerSrc = `${VENDOR}/pdf.worker.min.js`;

                const files = fflate.unzipSync(zip);
                const names = Object.keys(files).filter(name => name.endsWith('.pdf'));
                const output = { 'report.txt': files['report.txt'] };

                for (const [i, name] of names.entries()) {
                    progress.textContent = `جارٍ التحويل إلى صور: ${i + 1} من ${names.length}`;
                    const task = pdfjs.getDocument({ data: files[name], standardFontDataUrl: `${VENDOR}/standard_fonts/` });
                    const pdf = await task.promise;
                    for (let n = 1; n <= pdf.numPages; n++) {
                        const page = await pdf.getPage(n);
                        const viewport = page.getViewport({ scale: JPG_DPI / 72 });
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.ceil(viewport.width);
                        canvas.height = Math.ceil(viewport.height);
                        await page.render({ canvas, viewport, background: '#fff' }).promise;
                        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', JPG_QUALITY));
                        if (!blob) throw new Error('تعذّر تحويل الصفحة إلى صورة');
                        const suffix = pdf.numPages > 1 ? `_${n}` : '';
                        output[name.replace(/\.pdf$/, `${suffix}.jpg`)] = new Uint8Array(await blob.arrayBuffer());
                        canvas.width = canvas.height = 0; // free the memory
                    }
                    await task.destroy();
                }
                return fflate.zipSync(output, { level: 0 }); // JPGs do not compress further
            }

            function save(zip) {
                const now = new Date();
                const pad = n => String(n).padStart(2, '0');
                const url = URL.createObjectURL(new Blob([zip], { type: 'application/zip' }));
                const link = document.createElement('a');
                link.href = url;
                link.download = `invoices_${now.getFullYear()}${pad(now.getMonth() + 1)}${pad(now.getDate())}_${pad(now.getHours())}${pad(now.getMinutes())}.zip`;
                link.click();
                setTimeout(() => URL.revokeObjectURL(url), 10000);
            }

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                const jpg = event.submitter?.value === 'jpg';
                error.hidden = true;
                buttons.forEach(button => button.disabled = true);
                progress.textContent = 'جارٍ ختم الفواتير…';

                try {
                    let zip = await stampedZip();
                    if (jpg) zip = await toJpgZip(zip);
                    save(zip);
                    progress.textContent = 'تم التنزيل. راجع ملف report.txt داخل الملف المضغوط.';
                } catch (e) {
                    error.textContent = e instanceof TypeError ? 'تعذّر الاتصال بالخادم' : e.message;
                    error.hidden = false;
                    progress.textContent = '';
                } finally {
                    buttons.forEach(button => button.disabled = false);
                }
            });
        })();
    </script>
@endsection
