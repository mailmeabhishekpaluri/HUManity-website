(() => {
  'use strict';
  const endpoint = '/backend/api/conference/rsvp.php';
  const form = document.querySelector('#rsvp-form');
  const submit = document.querySelector('#submit-rsvp');
  const errorBox = document.querySelector('#form-error');
  const status = document.querySelector('#connection-status');
  const retry = document.querySelector('#retry-connection');
  let csrf = '';
  let busy = false;
  const requestKey = crypto.randomUUID();

  async function request(options = {}) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 35000);
    try {
      const response = await fetch(endpoint, { credentials: 'same-origin', cache: 'no-store', ...options, signal: controller.signal });
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(result.error || 'We could not save your RSVP. Please try again.');
      return result;
    } catch (error) {
      if (error.name === 'AbortError' || error instanceof TypeError || error instanceof SyntaxError) {
        throw new Error('The connection was interrupted. Please try again. Your details are still here.');
      }
      throw error;
    } finally {
      clearTimeout(timeout);
    }
  }

  async function connect() {
    retry.hidden = true;
    submit.disabled = true;
    status.textContent = 'Connecting to the RSVP form…';
    try {
      const result = await request();
      if (typeof result.csrf !== 'string' || !result.csrf) throw new Error('The form could not connect. Please try again.');
      csrf = result.csrf;
      submit.disabled = false;
      status.textContent = '';
    } catch (error) {
      status.textContent = error.message;
      retry.hidden = false;
    }
  }

  retry.addEventListener('click', connect);
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (busy || !csrf || !form.reportValidity()) return;
    errorBox.hidden = true;
    const values = new FormData(form);
    const body = Object.fromEntries(values.entries());
    body.invitationConfirmed = values.has('invitationConfirmed');
    body.csrf = csrf;
    body.requestKey = requestKey;
    busy = true;
    submit.disabled = true;
    submit.firstElementChild.textContent = 'Saving your response…';
    form.setAttribute('aria-busy', 'true');
    try {
      const result = await request({ method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
      if (!/^HCCF27-[A-F0-9]{10}$/.test(result.reference) || !['attending', 'declined'].includes(result.attendance)) throw new Error('We could not confirm your response. Please try again.');
      const attending = result.attendance === 'attending';
      document.querySelector('#confirmed-name').textContent = body.fullName.trim();
      document.querySelector('#confirmed-organisation').textContent = body.organisation.trim();
      document.querySelector('#confirmed-attendance').textContent = attending ? 'Attending' : 'Unable to attend';
      document.querySelector('#confirmed-reference').textContent = result.reference;
      document.querySelector('#confirmation-title').textContent = attending ? 'We look forward to welcoming you.' : 'Thank you for letting us know.';
      document.querySelector('#confirmation-message').textContent = attending ? 'Your attendance has been recorded. Thank you for being part of this conversation for children.' : 'Your response has been recorded. We appreciate you taking the time to reply.';
      document.querySelector('#calendar-links').hidden = !attending;
      if (result.confirmation === false) document.querySelector('#confirmation-message').textContent += ' We couldn’t send your confirmation email. Please save your reference below.';
      if (result.calendar === 'failed') document.querySelector('#confirmation-message').textContent += ' We could not confirm the calendar email. Please use the links below if attending, or contact HUManity for help.';
      else if (attending && result.calendar === 'sent') document.querySelector('#confirmation-message').textContent += ' Check your email for your private calendar invitation. The afternoon workshop is optional.';
      document.querySelector('#form-view').hidden = true;
      document.querySelector('#confirmation').hidden = false;
      document.querySelector('#rsvp').setAttribute('aria-labelledby', 'confirmation-title');
      document.querySelector('#confirmation-title').focus({ preventScroll: true });
      document.querySelector('#rsvp').scrollIntoView({ block: 'start' });
    } catch (error) {
      errorBox.textContent = error.message;
      errorBox.hidden = false;
      errorBox.scrollIntoView({ block: 'nearest' });
    } finally {
      busy = false;
      submit.disabled = false;
      submit.firstElementChild.textContent = 'Save my RSVP';
      form.removeAttribute('aria-busy');
    }
  });
  document.querySelector('#edit-rsvp').addEventListener('click', () => {
    document.querySelector('#confirmation').hidden = true;
    document.querySelector('#form-view').hidden = false;
    document.querySelector('#rsvp').setAttribute('aria-labelledby', 'rsvp-title');
    form.elements.attendance[0].focus({ preventScroll: true });
    document.querySelector('#rsvp').scrollIntoView({ block: 'start' });
  });
  document.querySelector('#save-confirmation').addEventListener('click', () => window.print());
  connect();
})();
