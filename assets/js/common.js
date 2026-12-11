/**
 * Shared MatiPickle Utilities: XSS escaping, formatting, strict 11-digit PH phone validation,
 * toast alerts, Notification Bell controller, and Printable Official Digital Receipt.
 */
window.MP = {
    esc: s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])),
    peso0: n => '₱' + (parseFloat(n) || 0).toLocaleString('en-PH', { maximumFractionDigits: 0 }),
    peso2: n => '₱' + (parseFloat(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
    initials: n => MP.esc((n || '?').trim().charAt(0).toUpperCase()),
    pill: (text, kind) => `<span class="pill pill-${kind}">${MP.esc(text)}</span>`,
    emptyRow: (cols, icon, text) => `<tr><td colspan="${cols}" class="empty"><i class="bi ${icon}"></i>${text}</td></tr>`,
    fmtDate: d => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`,

    toast(msg, ok = true, title = '') {
        const box = $('#toastBox');
        if (!box.length) return;
        const header = title ? `<div class="fw-bold small mb-1">${MP.esc(title)}</div>` : '';
        const el = $(`<div class="toast align-items-center text-bg-${ok ? 'success' : 'danger'}" role="alert">
            <div class="d-flex">
                <div class="toast-body fw-semibold">${header}<i class="bi ${ok ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'} me-2"></i>${MP.esc(msg)}</div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div></div>`);
        box.append(el);
        el[0].addEventListener('hidden.bs.toast', () => el.remove());
        new bootstrap.Toast(el[0], { delay: 4200 }).show();
    },

    fail(xhr) {
        MP.toast(xhr?.responseJSON?.message || 'Action failed. Please check your inputs and try again.', false);
    },

    bindStrictPhPhone(selector) {
        $(document).on('input paste keydown', selector, function (e) {
            if (e.type === 'keydown') {
                const allowed = ['Backspace', 'Delete', 'ArrowLeft', 'ArrowRight', 'Tab', 'Home', 'End'];
                if (allowed.includes(e.key) || e.ctrlKey || e.metaKey) return;
                if (!/^\d$/.test(e.key)) {
                    e.preventDefault();
                    return;
                }
                if (this.value.length >= 11 && this.selectionStart === this.selectionEnd) {
                    e.preventDefault();
                }
                return;
            }
            setTimeout(() => {
                const digits = this.value.replace(/\D/g, '').slice(0, 11);
                if (this.value !== digits) this.value = digits;
                const valid = /^09\d{9}$/.test(digits);
                $(this).toggleClass('is-valid', valid).toggleClass('is-invalid', digits.length > 0 && !valid);
            }, 0);
        });
    },

    isValidPhPhone(val) {
        return /^09\d{9}$/.test(String(val || '').trim());
    },

    haversineKm(lat1, lon1, lat2, lon2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) ** 2 +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    },

    openPrintableReceipt(b) {
        const w = window.open('', '_blank', 'width=520,height=680');
        if (!w) { MP.toast('Please allow pop-ups to print the official receipt.', false); return; }
        w.document.write(`<!DOCTYPE html><html><head><title>Official Receipt ${MP.esc(b.receipt_no || b.booking_ref)}</title>
        <style>
            body{font-family:Arial,sans-serif;padding:26px;color:#0f172a;background:#f8fafc}
            .box{background:#fff;border:2px solid #102655;border-radius:14px;padding:24px;max-width:440px;margin:0 auto}
            .hd{text-align:center;border-bottom:2px dashed #cbd5e1;padding-bottom:14px;margin-bottom:16px}
            .hd h2{margin:0;color:#102655;font-size:20px}
            .hd p{margin:4px 0 0;font-size:12px;color:#64748b}
            .badge{display:inline-block;background:#dcfce7;color:#15803d;padding:4px 12px;border-radius:99px;font-weight:700;font-size:12px;margin-top:8px}
            table{width:100%;border-collapse:collapse;font-size:13px}
            td{padding:6px 0;border-bottom:1px solid #f1f5f9}
            td.r{text-align:right;font-weight:700}
            .tot{font-size:18px;font-weight:800;color:#102655;border-top:2px solid #102655;padding-top:10px;margin-top:10px;display:flex;justify-content:space-between}
            .ft{text-align:center;font-size:11px;color:#64748b;margin-top:18px}
            .btn{display:block;width:100%;margin-top:16px;padding:10px;background:#102655;color:#fff;border:0;border-radius:8px;font-weight:700;cursor:pointer}
            @media print{.btn{display:none}body{background:#fff;padding:0}}
        </style></head><body><div class="box">
            <div class="hd">
                <h2>MatiPickle Official Receipt</h2>
                <p>City of Mati, Davao Oriental Pickleball Booking Platform</p>
                <div class="badge">${MP.esc(b.payment_status || 'Paid')} • ${MP.esc(b.status)}</div>
            </div>
            <table>
                <tr><td>Official Receipt #</td><td class="r">${MP.esc(b.receipt_no || 'PENDING')}</td></tr>
                <tr><td>Booking Reference</td><td class="r">${MP.esc(b.booking_ref)}</td></tr>
                <tr><td>Venue</td><td class="r">${MP.esc(b.court_name)}</td></tr>
                <tr><td>Court Owner</td><td class="r">${MP.esc(b.owner_name || '')}</td></tr>
                <tr><td>Barangay</td><td class="r">${MP.esc(b.barangay || '')}</td></tr>
                <tr><td>Player / Customer</td><td class="r">${MP.esc(b.player_name || '')}</td></tr>
                <tr><td>Court &amp; Type</td><td class="r">Court #${MP.esc(b.court_number)} (${MP.esc(b.booking_type)})</td></tr>
                <tr><td>Schedule</td><td class="r">${MP.esc(b.booking_date)} | ${MP.esc(String(b.start_time).slice(0,5))} - ${MP.esc(String(b.end_time).slice(0,5))}</td></tr>
                <tr><td>Payment Method</td><td class="r">${MP.esc(b.payment_method || 'Pay at Venue')}</td></tr>
                ${b.payment_reference ? `<tr><td>Payment Ref #</td><td class="r">${MP.esc(b.payment_reference)}</td></tr>` : ''}
                <tr><td>Paid At</td><td class="r">${MP.esc(b.paid_at || new Date().toLocaleString())}</td></tr>
            </table>
            <div class="tot"><span>TOTAL PAID</span><span>${MP.peso2(b.total_amount)}</span></div>
            <div class="ft">Present this receipt slip at the pickleball court reception desk.<br>${MP.esc(b.owner_remarks || '')}</div>
            <button class="btn" onclick="window.print()">Print / Save as PDF</button>
        </div></body></html>`);
        w.document.close();
    }
};

class NotificationBell {
    constructor({ badgeSel, listSel, markAllSel }) {
        this.$badge = $(badgeSel);
        this.$list = $(listSel);
        this.$markAll = $(markAllSel);
        this.lastSeenId = 0;
        this.initialized = false;

        this.$markAll.on('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            this.markRead(null);
        });

        this.$list.on('click', '.notif-item', (e) => {
            const nid = $(e.currentTarget).data('nid');
            if (nid) this.markRead(nid);
        });
    }

    load(announceNew = false) {
        $.getJSON('api/notifications.php', (res) => {
            if (!res || !res.success) return;
            const list = res.data || [];
            const unread = parseInt(res.unread_count) || 0;
            this.$badge.text(unread > 99 ? '99+' : unread).toggleClass('d-none', unread === 0);

            if (list.length > 0) {
                const top = list[0];
                if (this.initialized && announceNew && parseInt(top.notification_id) > this.lastSeenId && parseInt(top.is_read) === 0) {
                    MP.toast(top.message, true, top.title);
                }
                this.lastSeenId = Math.max(this.lastSeenId, parseInt(top.notification_id));
            }
            this.initialized = true;

            if (!list.length) {
                this.$list.html('<div class="px-3 py-3 small text-muted text-center">No notifications yet.</div>');
                return;
            }
            this.$list.html(list.map(n => `
                <div class="notif-item ${parseInt(n.is_read) === 0 ? 'unread' : ''}" data-nid="${n.notification_id}">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="fw-bold small">${MP.esc(n.title)}</div>
                        ${parseInt(n.is_read) === 0 ? '<span class="badge bg-primary" style="font-size:.62rem">NEW</span>' : ''}
                    </div>
                    <div class="small text-secondary mt-1">${MP.esc(n.message)}</div>
                    <div class="text-muted mt-1" style="font-size:.7rem"><i class="bi bi-clock me-1"></i>${MP.esc(n.created_at)}</div>
                </div>`).join(''));
        });
    }

    markRead(nid) {
        $.ajax({
            url: 'api/notifications.php',
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify(nid ? { notification_id: nid } : {}),
            success: () => this.load(false)
        });
    }
}
window.NotificationBell = NotificationBell;
