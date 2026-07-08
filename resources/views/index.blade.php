<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Receipt Automation — Sign in</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <main class="auth-page">
    <h1>Receipt Automation</h1>

    <section class="card">
      <h2>Log in</h2>
      <form id="login-form">
        <label>Username <input name="username" required autocomplete="username"></label>
        <label>Password <input name="password" type="password" required autocomplete="current-password"></label>
        <button type="submit">Log in</button>
      </form>
    </section>

    <section class="card">
      <h2>Register</h2>
      <form id="register-form">
        <label>Username <input name="username" required minlength="3" maxlength="50" autocomplete="username"></label>
        <label>Password <input name="password" type="password" required minlength="8" autocomplete="new-password"></label>
        <button type="submit">Create account</button>
      </form>
    </section>

    <p id="message" class="message" hidden></p>
  </main>

  <script src="/auth.js"></script>
</body>
</html>
