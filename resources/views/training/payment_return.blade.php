<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Climbing.ge — Payment</title>
<style>
    body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f6f7f9; color: #1d2127; }
    main { max-width: 420px; margin: 12vh auto; padding: 32px 24px; background: #fff; border-radius: 14px; text-align: center; box-shadow: 0 2px 12px rgba(0,0,0,.06); }
    h1 { font-size: 1.35rem; margin: 0 0 .6rem; }
    p { margin: 0 0 1.4rem; color: #5b6470; line-height: 1.5; }
    a.btn { display: inline-block; padding: 12px 22px; border-radius: 10px; background: #17917F; color: #fff; text-decoration: none; font-weight: 600; }
</style>
</head>
<body>
<main>
@if ($status === 'paid')
    <h1>Payment received — thank you!</h1>
    <p>Your training access is active. Go back to the app to start training.<br>გადახდა მიღებულია — დაბრუნდი აპლიკაციაში.</p>
@elseif ($status === 'pending')
    <h1>Payment is being processed…</h1>
    <p>This usually takes a few seconds. Go back to the app — it will update on its own.<br>გადახდა მუშავდება — დაბრუნდი აპლიკაციაში.</p>
@else
    <h1>Payment not completed</h1>
    <p>Nothing was charged. You can try again from the app.<br>გადახდა ვერ შესრულდა — სცადე თავიდან აპლიკაციიდან.</p>
@endif
@if ($link)
    <a class="btn" href="{{ $link }}">Back to the app</a>
@endif
</main>
</body>
</html>
