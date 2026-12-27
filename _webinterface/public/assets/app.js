// Confirmation questions and uploads in pieces. Everything else works without scripts.
'use strict';

document.addEventListener('submit', (event) => {
  const form = event.target;
  if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
    event.preventDefault();
    return;
  }
  const input = form.querySelector('input[type=file][data-upload]');
  if (input && input.files.length && !form.dataset.uploaded) {
    event.preventDefault();
    upload(form, input);
  }
});

async function upload(form, input) {
  const file = input.files[0];
  const bar = form.querySelector('progress');
  const state = form.querySelector('.upload-state');
  const button = form.querySelector('button.btn');
  const maxMb = Number(input.dataset.max);
  if (file.size > maxMb * 1048576) {
    state.textContent = `This file is larger than the limit of ${maxMb} MB. An administrator can raise it under Settings.`;
    return;
  }
  const send = (query, body) => fetch(input.dataset.upload + query, {
    method: 'POST',
    headers: { 'X-CSRF': form.elements.csrf.value, 'Content-Type': 'application/octet-stream' },
    body,
  });
  button.disabled = true;
  bar.hidden = false;
  try {
    const start = await send('', null);
    if (!start.ok) throw new Error(await reason(start));
    const { token } = await start.json();
    let offset = 0;
    let piece = 4 * 1048576;
    let failures = 0;
    while (offset < file.size) {
      let answer;
      try {
        answer = await send(`?token=${token}&offset=${offset}`, file.slice(offset, offset + piece));
      } catch {
        answer = null; // connection lost
      }
      if (answer && (answer.ok || answer.status === 409)) {
        offset = (await answer.json()).size;
        if (answer.ok) failures = 0;
      } else if (answer && [400, 413].includes(answer.status) && piece > 262144) {
        piece /= 2; // the web server accepts only smaller requests
        continue;
      } else if (answer && answer.status < 500) {
        throw new Error(await reason(answer));
      }
      if (!answer || !answer.ok) {
        if (++failures > 5) throw new Error('The connection to the server was lost. Please try again.');
        await new Promise((done) => setTimeout(done, 1000 * failures));
      }
      bar.value = (offset / file.size) * 100;
      state.textContent = `Uploading: ${Math.floor(bar.value)} %`;
    }
    state.textContent = 'Uploaded. Checking and preparing the package...';
    for (const [name, value] of [['upload_token', token], ['upload_name', file.name]]) {
      const hidden = document.createElement('input');
      Object.assign(hidden, { type: 'hidden', name, value });
      form.append(hidden);
    }
    input.disabled = true; // the file itself is not sent again
    form.dataset.uploaded = '1';
    form.submit();
  } catch (error) {
    state.textContent = error.message;
    button.disabled = false;
    bar.hidden = true;
  }
}

async function reason(answer) {
  try {
    return (await answer.json()).error;
  } catch {
    return `The upload was refused (${answer.status}). Reload the page and try again.`;
  }
}
