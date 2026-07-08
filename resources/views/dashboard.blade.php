<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Receipt Automation — Dashboard</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <header class="topbar">
    <h1>Receipt Automation</h1>
    <div>
      <span id="whoami"></span>
      <button id="logout-btn" class="secondary">Log out</button>
    </div>
  </header>

  <main class="dashboard">
    <section class="card">
      <h2>Upload a receipt or invoice</h2>
      <form id="upload-form">
        <input type="file" id="file-input" name="file" accept=".jpg,.jpeg,.png,.pdf" required>
        <button type="submit">Upload</button>
      </form>
      <p class="hint">Accepted: JPG, PNG, PDF (max 15 MB)</p>
      <p id="message" class="message" hidden></p>
    </section>

    <section class="card">
      <h2>Your files</h2>
      <table id="receipts-table">
        <thead>
          <tr><th>File</th><th>Uploaded</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody></tbody>
      </table>
      <p id="receipts-empty" class="hint" hidden>No files yet — upload one above.</p>
    </section>

    <section class="card">
      <h2>Your invoices</h2>
      <table id="invoices-table">
        <thead>
          <tr><th>ID</th><th>Contractor</th><th>Date</th><th>Total</th><th>Currency</th><th>Actions</th></tr>
        </thead>
        <tbody></tbody>
      </table>
      <p id="invoices-empty" class="hint" hidden>No invoices yet — process an uploaded file to create one.</p>
    </section>

    <section class="card" id="json-panel" hidden>
      <h2>Extracted JSON — <span id="json-filename"></span></h2>
      <pre id="json-output"></pre>
      <button id="copy-btn">Copy to clipboard</button>
      <button id="close-json-btn" class="secondary">Close</button>
    </section>
  </main>

  <script src="/dashboard.js"></script>
</body>
</html>
