@extends('master')

@section('title', 'ختم الفواتير')

@section('content')
    <div class="main-content">
        <div class="container mt-5">
            <div class="page-header">
                <div>
                    <h1>ختم فواتير ACT</h1>
                    <p class="page-subtitle">كتابة اسم التاجر ورقم المرجع تحت جدول الفاتورة، بالاعتماد على ملف الإكسل.</p>
                </div>
            </div>

            <div class="alert alert-danger" id="stamperError" role="alert" hidden></div>

            <form class="card" id="stamperForm" data-url="{{ route('stamper.store') }}">
                <div class="card-body">
                    <div class="mb-4">
                        <label for="excel" class="form-label">ملف الإكسل</label>
                        <input type="file" id="excel" class="form-control" accept=".xlsx,.xlsm" @required(! $sheet)>
                        <div class="form-text">
                            البوليصة في العمود C، والمرجع في D، واسم التاجر في E.
                            @if ($sheet)
                                إذا لم تختر ملفاً سيُستخدم آخر ملف مرفوع:
                                <b><bdi>{{ $sheet['name'] }}</bdi></b>
                                (<bdi class="num">{{ $sheet['uploaded'] }}</bdi> — {{ $sheet['count'] }} بوليصة).
                            @else
                                لم يُرفع أي ملف إكسل بعد.
                            @endif
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="pdfs" class="form-label">الفواتير (PDF)</label>
                        <input type="file" id="pdfs" class="form-control" accept=".pdf" multiple required>
                        <div class="form-text">يمكنك اختيار عدة فواتير مرة واحدة.</div>
                    </div>

                    <button type="submit" class="btn btn-success">متابعة للمراجعة</button>
                    <span class="panel-meta ms-2" id="stamperProgress" role="status"></span>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const MAX_FILES = 10;               // per request; PHP accepts 20
            const MAX_BYTES = 6 * 1024 * 1024;  // per request; stays under the usual 8 MB limit

            const form = document.getElementById('stamperForm');
            const button = form.querySelector('button');
            const error = document.getElementById('stamperError');
            const progress = document.getElementById('stamperProgress');

            async function post(url, data) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' },
                    body: data,
                });
                const body = await response.json().catch(() => ({}));
                if (response.ok) return body;
                if (response.status === 413) throw new Error('حجم الملف أكبر من الحد المسموح به على الخادم');
                if (response.status === 401 || response.status === 419) throw new Error('انتهت الجلسة، حدّث الصفحة وسجّل الدخول من جديد');
                throw new Error(response.status === 422 && body.message ? body.message : 'حدث خطأ أثناء الرفع، حاول مرة أخرى');
            }

            function batches(files) {
                const result = [];
                let size = 0;
                for (const file of files) {
                    const last = result[result.length - 1];
                    if (!last || last.length >= MAX_FILES || size + file.size > MAX_BYTES) {
                        result.push([file]);
                        size = file.size;
                    } else {
                        last.push(file);
                        size += file.size;
                    }
                }
                return result;
            }

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                error.hidden = true;
                button.disabled = true;
                progress.textContent = 'جارٍ التحضير…';

                try {
                    const files = [...document.getElementById('pdfs').files];
                    const excel = document.getElementById('excel').files[0];
                    const start = new FormData();
                    if (excel) start.append('excel', excel);
                    const job = await post(form.dataset.url, start);

                    let done = 0;
                    for (const batch of batches(files)) {
                        progress.textContent = `جارٍ رفع الفواتير وقراءتها: ${done} من ${files.length}`;
                        const data = new FormData();
                        batch.forEach(file => data.append('pdfs[]', file));
                        await post(job.upload_url, data);
                        done += batch.length;
                    }
                    window.location = job.review_url;
                } catch (e) {
                    error.textContent = e instanceof TypeError ? 'تعذّر الاتصال بالخادم' : e.message;
                    error.hidden = false;
                    progress.textContent = '';
                    button.disabled = false;
                }
            });

            // Coming back from the review page must not leave the button disabled
            window.addEventListener('pageshow', () => { button.disabled = false; progress.textContent = ''; });
        })();
    </script>
@endsection
