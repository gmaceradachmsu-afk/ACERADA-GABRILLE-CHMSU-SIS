/* ACERADA - Client-side UI Interactions & Chart Helpers */

document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('sidebar');
    const toggleBtn = document.getElementById('sidebarToggle');

    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', () => {
            if (window.innerWidth <= 960) {
                sidebar.classList.toggle('mobile-open');
            } else {
                sidebar.classList.toggle('collapsed');
                localStorage.setItem('acerada_sidebar_collapsed', sidebar.classList.contains('collapsed') ? '1' : '0');
            }
        });
        if (window.innerWidth > 960 && localStorage.getItem('acerada_sidebar_collapsed') === '1') {
            sidebar.classList.add('collapsed');
        }
    }

    // Notification dropdown
    const notifBtn = document.getElementById('notifBtn');
    const notifDropdown = document.getElementById('notifDropdown');
    if (notifBtn && notifDropdown) {
        notifBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            notifDropdown.classList.toggle('open');
        });
        document.addEventListener('click', () => notifDropdown.classList.remove('open'));
        notifDropdown.addEventListener('click', (e) => e.stopPropagation());
    }

    // Close modals on backdrop click
    document.querySelectorAll('.modal-backdrop').forEach(modal => {
        modal.addEventListener('click', (e) => {
            if (e.target === modal) {
                modal.classList.remove('open');
            }
        });
    });
});

function openModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.add('open');
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) el.classList.remove('open');
}

function confirmAction(message, formOrCallback) {
    if (window.confirm(message)) {
        if (typeof formOrCallback === 'function') {
            formOrCallback();
        } else if (formOrCallback && formOrCallback.submit) {
            formOrCallback.submit();
        }
        return true;
    }
    return false;
}
