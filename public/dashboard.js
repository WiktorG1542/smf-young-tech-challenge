'use strict';

const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const receiptsBody = document.querySelector('#receipts-table tbody');
const invoicesBody = document.querySelector('#invoices-table tbody');
const message = document.getElementById('message');
const receiptsEmpty = document.getElementById('receipts-empty');
const invoicesEmpty = document.getElementById('invoices-empty');
const jsonPanel = document.getElementById('json-panel');
const jsonOutput = document.getElementById('json-output');
const jsonFilename = document.getElementById('json-filename');

function showMessage(text, isError) {
  message.textContent = text;
  message.hidden = false;
  message.className = 'message ' + (isError ? 'error' : 'ok');
  setTimeout(() => { message.hidden = true; }, 5000);
}

async function api(method, path, body) {
  const opts = { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken } };
  if (body instanceof FormData) {
    opts.body = body;
  } else if (body !== undefined) {
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(body);
  }
  const res = await fetch(path, opts);
  if (res.status === 401) {
    window.location.href = '/';
    throw new Error('not authenticated');
  }
  return res;
}

function statusBadge(receipt) {
  const wrap = document.createElement('div');
  const span = document.createElement('span');
  span.className = 'status status-' + receipt.status;
  span.textContent = receipt.status === 'processing' || receipt.status === 'queued'
    ? 'processing…'
    : receipt.status;
  wrap.appendChild(span);
  if (receipt.error_message) {
    const note = document.createElement('div');
    note.className = 'hint';
    note.textContent = receipt.error_message;
    wrap.appendChild(note);
  }
  return wrap;
}

function actionButton(label, handler, secondary) {
  const btn = document.createElement('button');
  btn.textContent = label;
  if (secondary) btn.className = 'secondary';
  btn.addEventListener('click', handler);
  return btn;
}

function td(content) {
  const cell = document.createElement('td');
  if (content instanceof Node) {
    cell.appendChild(content);
  } else {
    cell.textContent = content ?? '—';
  }
  return cell;
}

async function loadReceipts() {
  const res = await api('GET', '/api/receipts');
  if (!res.ok) return;
  const receipts = await res.json();

  receiptsEmpty.hidden = receipts.length > 0;
  receiptsBody.replaceChildren();

  for (const r of receipts) {
    const tr = document.createElement('tr');
    tr.appendChild(td(r.original_filename));
    tr.appendChild(td(r.uploaded_at));
    tr.appendChild(td(statusBadge(r)));

    const actions = document.createElement('td');
    if (r.status !== 'queued' && r.status !== 'processing') {
      actions.appendChild(actionButton(r.status === 'uploaded' ? 'Process' : 'Reprocess', () => processReceipt(r.id)));
    }
    if (r.has_json) {
      actions.appendChild(actionButton('View JSON', () => viewJson(r), true));
    }
    actions.appendChild(actionButton('Delete', () => deleteReceipt(r), true));
    tr.appendChild(actions);

    receiptsBody.appendChild(tr);
  }
}

async function loadInvoices() {
  const res = await api('GET', '/api/invoices');
  if (!res.ok) return;
  const invoices = await res.json();

  invoicesEmpty.hidden = invoices.length > 0;
  invoicesBody.replaceChildren();

  for (const inv of invoices) {
    invoicesBody.appendChild(invoiceRow(inv));
  }
}

function invoiceRow(inv) {
  const tr = document.createElement('tr');
  tr.appendChild(td(inv.id));
  tr.appendChild(td(inv.contractor ? inv.contractor.name : null));
  tr.appendChild(td(inv.invoice_date));
  tr.appendChild(td(inv.total_amount));
  tr.appendChild(td(inv.currency));

  const actions = document.createElement('td');
  actions.appendChild(actionButton('Edit', () => editInvoiceRow(tr, inv)));
  actions.appendChild(actionButton('Delete', () => deleteInvoice(inv.id), true));
  tr.appendChild(actions);
  return tr;
}

function editInvoiceRow(tr, inv) {
  const dateInput = Object.assign(document.createElement('input'), { value: inv.invoice_date ?? '' });
  const totalInput = Object.assign(document.createElement('input'), { value: inv.total_amount ?? '' });
  const currencyInput = Object.assign(document.createElement('input'), { value: inv.currency ?? '' });

  const save = actionButton('Save', async () => {
    const res = await api('PUT', `/api/invoices/${inv.id}`, {
      invoice_date: dateInput.value || null,
      total_amount: totalInput.value || null,
      currency: currencyInput.value || null,
    });
    if (!res.ok) {
      const body = await res.json().catch(() => ({}));
      showMessage(body.message || 'Could not update invoice.', true);
    } else {
      showMessage('Invoice updated.', false);
    }
    loadInvoices();
  });
  const cancel = actionButton('Cancel', () => loadInvoices(), true);

  const actions = document.createElement('td');
  actions.appendChild(save);
  actions.appendChild(cancel);

  tr.replaceChildren(
    td(inv.id),
    td(inv.contractor ? inv.contractor.name : null),
    td(dateInput),
    td(totalInput),
    td(currencyInput),
    actions,
  );
}

async function deleteInvoice(id) {
  if (!window.confirm(`Delete invoice #${id}?`)) return;
  await api('DELETE', `/api/invoices/${id}`);
  loadInvoices();
}

async function processReceipt(id) {
  const res = await api('POST', `/api/receipts/${id}/process`);
  if (!res.ok) {
    const body = await res.json().catch(() => ({}));
    showMessage(body.message || 'Could not queue receipt.', true);
  }
  loadReceipts();
}

async function viewJson(receipt) {
  const res = await api('GET', `/api/receipts/${receipt.id}/json`);
  const body = await res.json().catch(() => ({}));
  if (!res.ok) {
    showMessage(body.message || 'No JSON available.', true);
    return;
  }
  jsonFilename.textContent = receipt.original_filename;
  jsonOutput.textContent = JSON.stringify(body, null, 2);
  jsonPanel.hidden = false;
  jsonPanel.scrollIntoView({ behavior: 'smooth' });
}

async function deleteReceipt(receipt) {
  if (!window.confirm(`Delete "${receipt.original_filename}"?`)) return;
  const res = await api('DELETE', `/api/receipts/${receipt.id}`);
  if (!res.ok) {
    const body = await res.json().catch(() => ({}));
    showMessage(body.message || 'Could not delete receipt.', true);
  }
  loadReceipts();
}

document.getElementById('upload-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const input = document.getElementById('file-input');
  if (!input.files.length) return;

  const formData = new FormData();
  formData.append('file', input.files[0]);

  const res = await api('POST', '/api/receipts', formData);
  const body = await res.json().catch(() => ({}));
  if (res.ok) {
    showMessage('Uploaded.', false);
    input.value = '';
    loadReceipts();
  } else {
    showMessage(body.message || 'Upload failed.', true);
  }
});

document.getElementById('copy-btn').addEventListener('click', async () => {
  await navigator.clipboard.writeText(jsonOutput.textContent);
  showMessage('JSON copied to clipboard.', false);
});

document.getElementById('close-json-btn').addEventListener('click', () => {
  jsonPanel.hidden = true;
});

document.getElementById('logout-btn').addEventListener('click', async () => {
  await api('POST', '/api/logout');
  window.location.href = '/';
});

api('GET', '/api/me')
  .then((res) => res.json())
  .then((user) => { document.getElementById('whoami').textContent = user.username; })
  .then(loadReceipts)
  .then(loadInvoices);

setInterval(() => { loadReceipts(); loadInvoices(); }, 2500);
