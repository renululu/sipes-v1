// assets/js/main.js

// Konfirmasi hapus/tolak
function confirmAction(msg, formId) {
    if (confirm(msg)) {
        document.getElementById(formId).submit();
    }
}

// Modal
function openModal(id) {
    document.getElementById(id).classList.add('open');
}
function closeModal(id) {
    document.getElementById(id).classList.remove('open');
}

// Preview nama file saat upload
document.addEventListener('DOMContentLoaded', function () {
    const fileInput = document.querySelector('input[type="file"]');
    if (fileInput) {
        fileInput.addEventListener('change', function () {
            const preview = document.getElementById('file-preview');
            if (preview && this.files[0]) {
                preview.textContent = '📎 ' + this.files[0].name;
            }
        });
    }

    // Auto close alert
    setTimeout(function () {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(function (a) {
            a.style.transition = 'opacity .5s';
            a.style.opacity = '0';
            setTimeout(() => a.remove(), 500);
        });
    }, 4000);
});
