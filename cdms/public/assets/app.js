// Ask before an action that changes or removes a record.
// The wording comes from data-confirm, data-detail and data-yes on the form.
const dialog = document.createElement('dialog');
dialog.setAttribute('aria-labelledby', 'dialog-title');
dialog.innerHTML = '<h2 id="dialog-title"></h2><p></p><div class="actions"><button type="button" class="plain">Go back</button><button type="button" class="yes"></button></div>';
document.body.append(dialog);
let pending = null;
dialog.querySelector('.plain').addEventListener('click', () => dialog.close());
dialog.querySelector('.yes').addEventListener('click', event => {
  event.target.disabled = true; // one click sends one request
  pending.submit();
});
dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); }); // click outside

document.querySelectorAll('form[data-confirm]').forEach(form =>
  form.addEventListener('submit', event => {
    event.preventDefault();
    pending = form;
    // textContent, never innerHTML, so names typed by users cannot inject code
    dialog.querySelector('h2').textContent = form.dataset.confirm;
    dialog.querySelector('p').textContent = form.dataset.detail;
    const yes = dialog.querySelector('.yes');
    yes.textContent = form.dataset.yes;
    yes.disabled = false;
    yes.classList.toggle('danger', 'danger' in form.dataset);
    dialog.showModal();
  }));

// Fill the listed price when a vehicle is chosen
const vehicle = document.getElementById('vehicle');
if (vehicle) {
  vehicle.addEventListener('change', () => {
    document.getElementById('selling_price').value = vehicle.selectedOptions[0].dataset.price || '';
  });
}
