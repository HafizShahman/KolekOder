{{-- Standalone password reset form (the emailed reset link opens this page).
     No build step: everything it needs is inline. --}}
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset password · {{ config('app.name', 'KolekOder') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px;
               background: #fafafa; color: #18181b; font: 14px/1.5 'Instrument Sans', ui-sans-serif, system-ui, sans-serif; }
        .card { width: 100%; max-width: 400px; background: #fff; border: 1px solid #e4e4e7; border-radius: 12px; }
        .card header { padding: 16px 20px; border-bottom: 1px solid #e4e4e7; }
        h1 { margin: 0; font-size: 18px; font-weight: 600; }
        form { padding: 20px; display: grid; gap: 16px; }
        label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600; line-height: 1; color: #52525b; }
        input { width: 100%; height: 48px; padding: 0 14px; border: 1px solid #e4e4e7; border-radius: 8px;
                font: inherit; color: inherit; background: #fff; }
        input:focus { outline: none; border-color: #71717a; box-shadow: 0 0 0 2px rgba(24, 24, 27, .2); }
        input[aria-invalid="true"] { border-color: #ef4444; }
        .error { margin: 6px 0 0; font-size: 13px; color: #dc2626; }
        button { height: 44px; border: 0; border-radius: 6px; background: #18181b; color: #fff;
                 font: inherit; font-weight: 600; cursor: pointer; }
        button:focus-visible { outline: none; box-shadow: 0 0 0 2px #fff, 0 0 0 4px rgba(24, 24, 27, .4); }
    </style>
</head>
<body>
    <main class="card">
        <header><h1>Reset your password</h1></header>
        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div>
                <label for="email">Email address</label>
                <input id="email" type="email" name="email" value="{{ $email ?? old('email') }}" required autocomplete="email"
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email')<p class="error" id="email-error">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="password">New password</label>
                <input id="password" type="password" name="password" required autocomplete="new-password" autofocus
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                @error('password')<p class="error" id="password-error">{{ $message }}</p>@enderror
            </div>

            <div>
                <label for="password-confirm">Confirm new password</label>
                <input id="password-confirm" type="password" name="password_confirmation" required autocomplete="new-password">
            </div>

            <button type="submit">Reset password</button>
        </form>
    </main>
</body>
</html>
