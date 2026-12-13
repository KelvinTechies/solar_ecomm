<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SolarVast - Email Verification</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f7fb; font-family: Arial, sans-serif; color: #18304b; }
        .card { width: min(520px, calc(100% - 32px)); background: #fff; border-radius: 18px; padding: 48px 36px; text-align: center; box-shadow: 0 18px 45px rgba(24,48,75,.12); }
        .icon { width: 84px; height: 84px; margin: 0 auto 24px; border-radius: 50%; display: grid; place-items: center; font-size: 46px; }
        .success .icon { background: #dcfce7; color: #16a34a; }
        .failed .icon { background: #fee2e2; color: #dc2626; }
        h1 { margin: 0 0 12px; font-size: 28px; }
        p { margin: 0; color: #64748b; line-height: 1.7; }
    </style>
</head>
<body>
    <main class="card {{ $success ? 'success' : 'failed' }}">
        <div class="icon">{{ $success ? '✓' : '!' }}</div>
        <h1>{{ $success ? 'Email Verified' : 'Verification Failed' }}</h1>
        <p>{{ $message }}</p>
    </main>
</body>
</html>
