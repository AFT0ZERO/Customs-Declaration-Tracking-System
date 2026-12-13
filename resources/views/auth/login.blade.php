<x-guest-layout>
    <div>
        <h1 class="auth-title">تسجيل الدخول</h1>
        <p class="auth-sub">أدخل رقم المستخدم وكلمة المرور للمتابعة</p>
    </div>

    <!-- Session Status -->
    @if (session('status'))
        <div class="alert alert-success m-0">
            {{ session('status') }}
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- User ID -->
        <div>
            <label for="userId" class="form-label">رقم المستخدم</label>
            <input id="userId" class="form-control @error('userId') is-invalid @enderror" type="text" name="userId"
                value="{{ old('userId') }}" autofocus tabindex="1" autocomplete="username"
                onkeypress="if(event.key === 'Enter') { event.preventDefault(); document.getElementById('password').focus(); }">
            @error('userId')
                <div class="text-danger small mt-2">{{ $message }}</div>
            @enderror
        </div>

        <!-- Password -->
        <div>
            <label for="password" class="form-label">{{ __('auth.password') }}</label>
            <input id="password" class="form-control @error('password') is-invalid @enderror" type="password"
                name="password" autocomplete="current-password" tabindex="2"
                onkeypress="if(event.key === 'Enter') { event.preventDefault(); document.getElementById('login-button').click(); }">
            @error('password')
                <div class="text-danger small mt-2">{{ $message }}</div>
            @enderror
        </div>

        <button type="submit" class="btn btn-success" id="login-button" tabindex="3">
            {{ __('auth.login') }}
        </button>

        @if (Route::has('password.request'))
            <a class="text-center small" href="{{ route('password.request') }}">
                {{ __('auth.forgot_password') }}
            </a>
        @endif
    </form>
</x-guest-layout>
