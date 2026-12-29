// Checkout fragments can replace the prompt after the initial page load.
document.addEventListener('click', function (event) {
    const link = event.target.closest('a.bluem-identify-button');
    if (!link || link.origin !== window.location.origin) {
        return;
    }
    event.preventDefault();
    const form = document.createElement('form');
    form.method = 'post';
    form.action = link.href;
    const nonce = document.createElement('input');
    nonce.type = 'hidden';
    nonce.name = 'bluem_idin_nonce';
    nonce.value = window.bluemIdentity.nonce;
    form.appendChild(nonce);
    document.body.appendChild(form);
    form.submit();
});
