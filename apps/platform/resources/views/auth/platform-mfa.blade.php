<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verify platform access · {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light; font-family: Inter, ui-sans-serif, system-ui, sans-serif; background: #f4f2ff; color: #17152b; }
        * { box-sizing: border-box; }
        body { min-height: 100vh; margin: 0; display: grid; place-items: center; padding: 24px; }
        main { width: min(100%, 440px); background: white; border: 1px solid #e8e4fa; border-radius: 24px; padding: 32px; box-shadow: 0 24px 70px rgba(68, 48, 132, .14); }
        small { color: #7656d8; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; }
        h1 { margin: 10px 0 8px; font-size: 28px; }
        p { color: #66617a; line-height: 1.55; }
        label { display: block; margin: 24px 0 8px; font-weight: 700; }
        input { width: 100%; border: 1px solid #d9d4ec; border-radius: 14px; padding: 14px 16px; font: inherit; letter-spacing: .08em; }
        input:focus { outline: 3px solid #e6ddff; border-color: #7656d8; }
        button { width: 100%; margin-top: 16px; border: 0; border-radius: 14px; padding: 14px 18px; color: white; background: #6542d3; font: inherit; font-weight: 800; cursor: pointer; }
        .error { margin-top: 10px; color: #b42318; font-size: 14px; }
    </style>
</head>
<body>
<main>
    <small>Protected platform session</small>
    <h1>Verify it’s you</h1>
    <p>Enter the six-digit code from your authenticator, or one unused recovery code.</p>
    <form method="post" action="{{ route('platform.mfa.challenge.store') }}">
        @csrf
        <label for="challenge">Authenticator or recovery code</label>
        <input id="challenge" name="challenge" type="text" autocomplete="one-time-code" required autofocus maxlength="32">
        @error('challenge')<div class="error" role="alert">{{ $message }}</div>@enderror
        <button type="submit">Verify secure session</button>
    </form>
</main>
</body>
</html>
