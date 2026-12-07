const API = 'api/index.php?route=';
const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

const state = {
    clients: [],
    products: [],
    invoices: [],
    users: [],
    settings: {},
    items: [],
    nextInvoiceNumber: 'Borrador',
    currentView: 'dashboard',
    editingClientId: null,
    returnToInvoice: false,
    editingProductId: null,
    editingUserId: null,
    settingsTab: 'general',
    currentUser: null,
    csrfToken: null,
    pagination: {
        history: { page: 1, perPage: 10 },
        reports: { page: 1, perPage: 10 },
        clients: { page: 1, perPage: 8 },
        products: { page: 1, perPage: 8 },
        users: { page: 1, perPage: 8 },
    },
};

document.addEventListener('DOMContentLoaded', async () => {
    document.getElementById('issueDate').valueAsDate = new Date();
    bindGlobalEvents();
    bindInvoiceEvents();
    await checkSession();
});

function bindGlobalEvents() {
    document.getElementById('loginForm').addEventListener('submit', handleLogin);
    document.getElementById('loginEmail').addEventListener('input', clearLoginError);
    document.getElementById('loginPassword').addEventListener('input', clearLoginError);

    document.querySelectorAll('[data-view]').forEach(link => {
        link.addEventListener('click', event => {
            event.preventDefault();
            state.returnToInvoice = event.currentTarget.dataset.return === 'invoice';
            showView(event.currentTarget.dataset.view);
        });
    });

    document.querySelectorAll('[data-close]').forEach(button => {
        button.addEventListener('click', () => button.closest('.modal').classList.remove('open'));
    });

    // Delegados en el documento: cubren tambien los inputs que se redibujan (items y formulario de productos)
    document.addEventListener('keydown', blockNumericKeys);
    document.addEventListener('paste', cleanNumericPaste);
}

/* ============================================
   CAMPOS NUMERICOS (solo interfaz; la API mantiene su propia validacion)
   ============================================ */
const NUMERIC_FIELDS = '[data-field="quantity"], [data-field="descuento_pct"], #descuentoGlobal, #productForm [name="price"], #productForm [name="stock"]';

function blockNumericKeys(event) {
    if (event.target.matches?.(NUMERIC_FIELDS) && ['e', 'E', '+', '-'].includes(event.key)) {
        event.preventDefault();
    }
}

function cleanNumericPaste(event) {
    if (!event.target.matches?.(NUMERIC_FIELDS)) return;
    const text = event.clipboardData?.getData('text') || '';
    if (/[eE+-]/.test(text)) {
        // Se rechaza en vez de limpiar: quitar el "-" de "-5" cambiaria el sentido del valor
        event.preventDefault();
        toast('Pegado rechazado: el valor no puede contener los signos -, + ni la letra e.', 'warning');
    }
}

function clampPercent(value) {
    const number = Number(value);
    return Number.isFinite(number) ? Math.min(100, Math.max(0, number)) : 0;
}

function normalizeGlobalDiscount(event) {
    const value = Number(event.target.value);
    const pct = clampPercent(value);
    if (pct !== value) {
        toast('El descuento global debe estar entre 0 y 100.', 'warning');
    }
    event.target.value = pct;
    renderTotals();
}

function bindInvoiceEvents() {
    document.getElementById('productSearch').addEventListener('input', renderProductOptions);
    document.getElementById('addItemBtn').addEventListener('click', addSelectedProduct);
    document.getElementById('previewBtn').addEventListener('click', () => {
        renderPreview();
        openModal('previewModal');
    });
    document.getElementById('saveFromPreview').addEventListener('click', submitInvoice);
    document.getElementById('invoiceForm').addEventListener('submit', event => {
        event.preventDefault();
        submitInvoice();
    });
    document.getElementById('invoiceForm').addEventListener('reset', () => {
        state.items = [];
        setTimeout(renderItems, 0);
    });
    document.getElementById('descuentoGlobal').addEventListener('input', renderTotals);
    document.getElementById('descuentoGlobal').addEventListener('change', normalizeGlobalDiscount);
}

function togglePassword() {
    const input = document.getElementById('loginPassword');
    const eyeOpen = document.getElementById('eyeOpen');
    const eyeClosed = document.getElementById('eyeClosed');
    if (input.type === 'password') {
        input.type = 'text';
        eyeOpen.style.display = 'none';
        eyeClosed.style.display = 'block';
    } else {
        input.type = 'password';
        eyeOpen.style.display = 'block';
        eyeClosed.style.display = 'none';
    }
}

function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    const isOpen = sidebar.classList.toggle('open');

    let backdrop = document.querySelector('.sidebar-backdrop');
    if (!backdrop) {
        backdrop = document.createElement('div');
        backdrop.className = 'sidebar-backdrop';
        backdrop.addEventListener('click', toggleSidebar);
        document.body.appendChild(backdrop);
    }

    if (isOpen) {
        backdrop.classList.add('visible');
    } else {
        backdrop.classList.remove('visible');
    }
}

async function checkSession() {
    try {
        const data = await apiGet('/auth/me');
        if (data.ok) {
            state.currentUser = data.data;
            state.csrfToken = data.csrf_token || null;
            document.getElementById('loginScreen').classList.add('dismissed');
            await loadInitialData();
            showView('dashboard');
        } else {
            document.getElementById('loginScreen').classList.remove('dismissed');
        }
    } catch {
        document.getElementById('loginScreen').classList.remove('dismissed');
    }
}

async function handleLogin(event) {
    event.preventDefault();
    const email = document.getElementById('loginEmail').value;
    const password = document.getElementById('loginPassword').value;
    const errorDiv = document.getElementById('loginError');
    const loginBtn = document.getElementById('loginBtn');

    errorDiv.style.display = 'none';
    errorDiv.textContent = '';

    if (!email || !password) {
        showLoginError('Ingrese correo y contrasena.');
        return;
    }

    showLoading(loginBtn, 'Ingresando...');

    try {
        const formData = new URLSearchParams();
        formData.append('email', email);
        formData.append('password', password);

        const response = await fetch(API + '/auth/login', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: formData.toString(),
        });
        const data = await response.json();

        if (!data.ok) {
            showLoginError(data.message || 'Credenciales incorrectas.');
            hideLoading(loginBtn);
            return;
        }

        state.currentUser = data.data;
        state.csrfToken = data.csrf_token;
        document.getElementById('loginScreen').classList.add('dismissed');
        document.getElementById('loginPassword').value = '';
        toast('Sesion iniciada correctamente.');
        await loadInitialData();
        showView('dashboard');
    } catch (error) {
        showLoginError('Error de conexion con el servidor.');
    } finally {
        hideLoading(loginBtn);
    }
}

function showLoginError(message) {
    const errorDiv = document.getElementById('loginError');
    errorDiv.textContent = message;
    errorDiv.style.display = 'block';
}

function clearLoginError() {
    const errorDiv = document.getElementById('loginError');
    errorDiv.style.display = 'none';
    errorDiv.textContent = '';
}

async function handleLogout() {
    try {
        await apiPost('/auth/logout', {});
    } catch {}
    state.currentUser = null;
    state.csrfToken = null;
    document.getElementById('loginScreen').classList.remove('dismissed');
    document.getElementById('loginPassword').value = '';
    toast('Sesion cerrada correctamente.');
}

async function loadInitialData() {
    const [clients, products, invoices, settings, nextNumber] = await Promise.all([
        apiGet('/clients'),
        apiGet('/products'),
        apiGet('/invoices'),
        apiGet('/settings'),
        apiGet('/invoices/next-number'),
    ]);

    state.clients = clients.data || [];
    state.products = products.data || [];
    state.invoices = invoices.data || [];
    state.settings = settings.data || {};
    state.nextInvoiceNumber = nextNumber.data || 'Borrador';

    if (state.currentUser?.role === 'admin') {
        const users = await apiGet('/users');
        state.users = users.data || [];
    }

    renderClients();
    renderProductOptions();
    renderItems();
    updateTopbar();
}

function updateTopbar() {
    const user = state.currentUser;
    if (!user) return;
    const initials = user.name.split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase();
    document.getElementById('topbarAvatar').textContent = initials;
    document.getElementById('topbarName').textContent = user.name;
    document.getElementById('topbarRole').textContent = user.role === 'admin' ? 'Administrador' : 'Facturacion';
}

async function refreshNextInvoiceNumber() {
    const nextNumber = await apiGet('/invoices/next-number');
    state.nextInvoiceNumber = nextNumber.data || 'Borrador';
}

async function apiGet(route) {
    const response = await fetch(API + route);
    return response.json();
}

async function apiPost(route, payload) {
    return apiSend('POST', route, payload);
}

async function apiPut(route, payload) {
    return apiSend('PUT', route, payload);
}

async function apiDelete(route) {
    return apiSend('DELETE', route);
}

async function apiSend(method, route, payload = null) {
    const options = {
        method,
        headers: { 'Content-Type': 'application/json' },
    };

    if (state.csrfToken) {
        options.headers['X-CSRF-Token'] = state.csrfToken;
    }

    if (payload !== null) {
        options.body = JSON.stringify(payload);
    }

    const response = await fetch(API + route, options);

    if (response.status === 401) {
        state.currentUser = null;
        state.csrfToken = null;
        document.getElementById('loginScreen').classList.remove('dismissed');
        throw new Error('Sesion expirada. Inicie sesion nuevamente.');
    }

    const data = await response.json();
    if (!response.ok) {
        throw new Error(data.message || 'No se pudo completar la solicitud.');
    }
    return data;
}

function showView(view) {
    state.currentView = view;
    document.querySelectorAll('.view-panel').forEach(panel => panel.classList.add('hidden'));
    document.getElementById(`view-${view}`)?.classList.remove('hidden');
    document.querySelectorAll('.nav a').forEach(link => link.classList.toggle('active', link.dataset.view === view));

    const renderers = {
        dashboard: renderDashboard,
        history: renderHistoryView,
        clients: renderClientsView,
        products: renderProductsView,
        reports: renderReportsView,
        users: renderUsersView,
        settings: renderSettingsView,
        profile: renderProfileView,
        invoice: () => {
            renderClients();
            renderProductOptions();
            renderItems();
        },
    };

    renderers[view]?.();
}

function pageHeader(title, subtitle, action = '') {
    return `
        <div class="page-head">
            <div>
                <h2>${title}</h2>
                <p>${subtitle}</p>
            </div>
            ${action}
        </div>
    `;
}

/* ============================================
   UI HELPERS — SKELETONS, LOADING, TOAST
   ============================================ */
function skeletonCards(count = 4) {
    return Array.from({ length: count }, () => `
        <div class="skeleton-card">
            <div class="skeleton skeleton-title"></div>
            <div class="skeleton skeleton-value"></div>
            <div class="skeleton skeleton-sub"></div>
        </div>
    `).join('');
}

function skeletonTable(rows = 5, cols = 7) {
    return Array.from({ length: rows }, () => `
        <div class="skeleton-row">
            ${Array.from({ length: cols }, () => '<div class="skeleton skeleton-cell"></div>').join('')}
        </div>
    `).join('');
}

function skeletonChart() {
    const bars = [40, 65, 50, 80, 55, 70, 45, 90];
    return `
        <div class="skeleton-chart">
            ${bars.map(h => `<div class="skeleton skeleton-bar" style="height:${h}%"></div>`).join('')}
        </div>
    `;
}

function skeletonSurface(heading = true, rows = 3) {
    return `
        <div class="skeleton-surface">
            ${heading ? '<div class="skeleton skeleton-heading"></div>' : ''}
            ${Array.from({ length: rows }, () => '<div class="skeleton skeleton-text w-100"></div>').join('')}
        </div>
    `;
}

function showLoading(button, text = 'Procesando...') {
    if (!button) return;
    button._originalHTML = button.innerHTML;
    button.classList.add('loading');
    button.disabled = true;
    button.innerHTML = `<span></span> ${text}`;
}

function hideLoading(button) {
    if (!button) return;
    button.classList.remove('loading');
    button.disabled = false;
    if (button._originalHTML) {
        button.innerHTML = button._originalHTML;
    }
}

function emptyState(icon, title, description, actionHtml = '') {
    return `
        <div class="empty-state">
            ${icon}
            <h4>${title}</h4>
            <p>${description}</p>
            ${actionHtml}
        </div>
    `;
}

const emptyIcons = {
    invoices: `<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14,2 14,8 20,8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>`,
    clients: `<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>`,
    products: `<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>`,
    users: `<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>`,
    search: `<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>`,
};

/* ============================================
   ICONS
   ============================================ */
const icons = {
    dashboard: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
    invoice: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14,2 14,8 20,8"/></svg>',
    client: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
    edit: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>',
    trash: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3,6 5,6 21,6"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>',
    search: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6b7280" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>',
    plus: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
    eye: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
    chevronLeft: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15,18 9,12 15,6"/></svg>',
    chevronRight: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9,18 15,12 9,6"/></svg>',
    download: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="7,10 12,15 17,10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
    print: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6,9 6,2 18,2 18,9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>',
    save: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17,21 17,13 7,13 7,21"/><polyline points="7,3 7,8 15,8"/></svg>',
    x: '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
};

/* ============================================
   DASHBOARD
   ============================================ */
function renderDashboard() {
    const totalSales = state.invoices.reduce((sum, invoice) => sum + Number(invoice.total), 0);
    const issued = state.invoices.filter(invoice => invoice.status === 'emitido').length;
    const pending = state.invoices.filter(invoice => invoice.status === 'borrador').length;
    const lowStock = state.products.filter(product => Number(product.stock) <= 5).length;

    const monthNames = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    const salesByMonth = {};
    const now = new Date();
    for (let i = 5; i >= 0; i--) {
        const d = new Date(now.getFullYear(), now.getMonth() - i, 1);
        const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
        salesByMonth[key] = { label: monthNames[d.getMonth()], total: 0 };
    }
    state.invoices.forEach(invoice => {
        if (!invoice.issue_date) return;
        const d = new Date(invoice.issue_date);
        const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
        if (salesByMonth[key]) {
            salesByMonth[key].total += Number(invoice.total);
        }
    });
    const chartData = Object.values(salesByMonth);
    const maxSale = Math.max(...chartData.map(m => m.total), 1);

    const recentInvoices = state.invoices.slice(0, 5);
    const recentActivity = [];
    state.invoices.slice(0, 5).forEach(invoice => {
        const date = invoice.created_at ? new Date(invoice.created_at) : new Date(invoice.issue_date);
        const timeStr = date.toLocaleTimeString('es-PA', { hour: '2-digit', minute: '2-digit' });
        recentActivity.push({
            time: timeStr,
            text: `Factura ${invoice.invoice_number} creada para ${invoice.client_name}`,
            type: 'invoice',
        });
    });
    state.clients.slice(0, 2).forEach(client => {
        recentActivity.push({
            time: 'Hoy',
            text: `Cliente "${client.name}" registrado en el sistema`,
            type: 'client',
        });
    });
    if (recentActivity.length === 0) {
        recentActivity.push(
            { time: '--:--', text: 'Bienvenido al sistema de facturacion', type: 'info' },
            { time: '--:--', text: 'Cree su primera factura para comenzar', type: 'info' }
        );
    }

    document.getElementById('view-dashboard').innerHTML = `
        ${pageHeader('Dashboard Principal', 'Resumen operativo de facturacion, clientes y productos.', `
            <button class="primary-button" data-view="invoice">
                ${icons.plus} Nueva Factura
            </button>
        `)}
        <section class="metric-grid">
            <article class="metric-card blue animate-fade-in-up stagger-1">
                <span>Ventas del Mes</span>
                <strong>${money.format(totalSales)}</strong>
                <span class="trend up">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23,6 13.5,15.5 8.5,10.5 1,18"/></svg>
                    +${issued} emitidas
                </span>
            </article>
            <article class="metric-card green animate-fade-in-up stagger-2">
                <span>Facturas Emitidas</span>
                <strong>${issued}</strong>
                <small>${pending} borradores</small>
            </article>
            <article class="metric-card yellow animate-fade-in-up stagger-3">
                <span>Clientes Registrados</span>
                <strong>${state.clients.length}</strong>
                <small>activos</small>
            </article>
            <article class="metric-card red animate-fade-in-up stagger-4">
                <span>Productos en Stock</span>
                <strong>${state.products.length}</strong>
                <small>${lowStock} bajo stock</small>
            </article>
        </section>
        <section class="dashboard-grid">
            <div class="surface animate-fade-in-up">
                <h3>Ventas por mes</h3>
                <div class="bar-chart" title="Ventas de los ultimos 6 meses">
                    ${chartData.map((m, i) => `<i style="height:${Math.max((m.total / maxSale) * 100, 5)}%" title="${m.label}: ${money.format(m.total)}"><span>${m.label}</span></i>`).join('')}
                </div>
            </div>
            <div class="surface quick-actions animate-fade-in-up">
                <h3>Acciones rapidas</h3>
                <button class="secondary-button" data-view="invoice">
                    ${icons.invoice} Crear Factura
                </button>
                <button class="secondary-button" data-view="clients">
                    ${icons.client} Crear Cliente
                </button>
                <button class="secondary-button" data-view="products">
                    ${icons.plus} Nuevo Producto
                </button>
            </div>
        </section>
        <section class="dashboard-grid">
            <div class="surface animate-fade-in-up">
                <h3>Ultimas Facturas Emitidas</h3>
                ${recentInvoices.length > 0 ? invoiceTable(recentInvoices) : emptyState(emptyIcons.invoices, 'Sin facturas', 'Aun no se han emitido facturas. Cree su primera factura para comenzar.', '<button class="primary-button" data-view="invoice">' + icons.plus + ' Nueva Factura</button>')}
            </div>
            <div class="surface animate-fade-in-up">
                <h3>Actividad Reciente</h3>
                <div class="activity-feed">
                    ${recentActivity.map(activity => `
                        <div class="activity-item">
                            <div class="activity-dot"></div>
                            <span class="activity-time">${activity.time}</span>
                            <span class="activity-text">${activity.text}</span>
                        </div>
                    `).join('')}
                </div>
            </div>
        </section>
    `;
    bindViewInvoiceButtons();
    rebindViewButtons();
}

function barChart() {
    const values = [42, 58, 36, 72, 64, 88, 76, 92];
    return values.map((value, index) => `<i style="height:${value}%"><span>Ene ${index + 1}</span></i>`).join('');
}

/* ============================================
   HISTORY VIEW
   ============================================ */
function renderHistoryView() {
    const { page, perPage } = state.pagination.history;
    const totalPages = Math.ceil(state.invoices.length / perPage);
    const paginatedInvoices = state.invoices.slice((page - 1) * perPage, page * perPage);
    const start = (page - 1) * perPage + 1;
    const end = Math.min(page * perPage, state.invoices.length);

    document.getElementById('view-history').innerHTML = `
        ${pageHeader('Historial de Facturas', 'Gestiona y revisa todas las facturas emitidas por el sistema.', `
            <button class="primary-button" data-view="invoice">
                ${icons.plus} Nueva Factura
            </button>
        `)}
        <section class="surface filters-row animate-fade-in-up">
            <div class="search-box">
                ${icons.search}
                <input id="historySearch" type="search" placeholder="Buscar por cliente o numero de factura">
            </div>
            <select id="historyClientFilter"><option value="">Todos los clientes</option>${state.clients.map(c => `<option value="${escapeHtml(c.name)}">${escapeHtml(c.name)}</option>`).join('')}</select>
        </section>
        <section class="surface animate-fade-in-up">
            ${state.invoices.length > 0 ? `
                ${invoiceTable(paginatedInvoices)}
                <div class="pagination">
                    <span>Mostrando ${start} a ${end} de ${state.invoices.length} facturas</span>
                    <div class="pagination-buttons">
                        <button ${page <= 1 ? 'disabled' : ''} onclick="changePagination('history', ${page - 1})">
                            ${icons.chevronLeft}
                        </button>
                        ${Array.from({ length: totalPages }, (_, i) => `
                            <button class="${page === i + 1 ? 'active' : ''}" onclick="changePagination('history', ${i + 1})">${i + 1}</button>
                        `).join('')}
                        <button ${page >= totalPages ? 'disabled' : ''} onclick="changePagination('history', ${page + 1})">
                            ${icons.chevronRight}
                        </button>
                    </div>
                </div>
            ` : emptyState(emptyIcons.invoices, 'Sin facturas emitidas', 'Las facturas que cree apareceran aqui. Comience creando su primera factura.', '<button class="primary-button" data-view="invoice">' + icons.plus + ' Nueva Factura</button>')}
        </section>
    `;
    document.getElementById('historySearch')?.addEventListener('input', () => {
        state.pagination.history.page = 1;
        filterHistory();
    });
    document.getElementById('historyClientFilter')?.addEventListener('change', () => {
        state.pagination.history.page = 1;
        filterHistory();
    });
    bindViewInvoiceButtons();
    rebindViewButtons();
}

function filterHistory() {
    const query = document.getElementById('historySearch').value.toLowerCase();
    const clientName = document.getElementById('historyClientFilter').value;

    let filtered = state.invoices;

    if (clientName) {
        filtered = filtered.filter(invoice => invoice.client_name === clientName);
    }

    if (query) {
        filtered = filtered.filter(invoice => `${invoice.invoice_number} ${invoice.client_name}`.toLowerCase().includes(query));
    }

    const { perPage } = state.pagination.history;
    const totalPages = Math.ceil(filtered.length / perPage);
    const page = Math.min(state.pagination.history.page, totalPages || 1);
    const paginated = filtered.slice((page - 1) * perPage, page * perPage);
    const start = filtered.length > 0 ? (page - 1) * perPage + 1 : 0;
    const end = Math.min(page * perPage, filtered.length);

    const section = document.querySelectorAll('#view-history .surface')[1];
    section.innerHTML = `
        ${invoiceTable(paginated)}
        <div class="pagination">
            <span>Mostrando ${start} a ${end} de ${filtered.length} facturas</span>
            <div class="pagination-buttons">
                <button ${page <= 1 ? 'disabled' : ''} onclick="filterHistoryPage(${page - 1})">
                    ${icons.chevronLeft}
                </button>
                ${Array.from({ length: totalPages }, (_, i) => `
                    <button class="${page === i + 1 ? 'active' : ''}" onclick="filterHistoryPage(${i + 1})">${i + 1}</button>
                `).join('')}
                <button ${page >= totalPages ? 'disabled' : ''} onclick="filterHistoryPage(${page + 1})">
                    ${icons.chevronRight}
                </button>
            </div>
        </div>
    `;
    bindViewInvoiceButtons();
}

function filterHistoryPage(newPage) {
    state.pagination.history.page = newPage;
    filterHistory();
}

function changePagination(section, page) {
    state.pagination[section].page = page;
    showView(state.currentView);
}

function bindViewInvoiceButtons() {
    document.querySelectorAll('.view-invoice-btn').forEach(btn => {
        btn.addEventListener('click', () => viewInvoice(Number(btn.dataset.viewInvoiceId)));
    });
}

async function viewInvoice(id) {
    const data = await apiGet('/invoice&id=' + id);
    if (!data.ok) {
        toast('Factura no encontrada.');
        return;
    }
    const invoice = data.data;
    const items = invoice.items || [];
    const rows = items.map((item, idx) => {
        const descuentoPct = item.descuento_pct || 0;
        const lineSubtotal = item.quantity * item.unit_price;
        const descuentoMonto = lineSubtotal * (descuentoPct / 100);
        const netoItem = lineSubtotal - descuentoMonto;
        const itbmsValor = netoItem * 0.07;
        return `
        <tr>
            <td class="num">${idx + 1}</td>
            <td>${escapeHtml(item.code || '')}</td>
            <td>${escapeHtml(item.name || item.description || '')}</td>
            <td class="num">${item.quantity}</td>
            <td class="num">${money.format(Number(item.unit_price))}</td>
            <td class="num">${descuentoPct > 0 ? descuentoPct + '%' : '-'}</td>
            <td class="num">${money.format(itbmsValor)}</td>
            <td class="num">${money.format(Number(item.line_total))}</td>
        </tr>
    `}).join('');

    const statusLabels = { emitido: 'Emitida', borrador: 'Borrador', cancelado: 'Cancelada', pagado: 'Pagada' };
    const statusLabel = statusLabels[invoice.status] || invoice.status;
    const cufe = invoice.cufe || '';
    const qrPath = invoice.qr_path || '';

    const tipoEmisionLabels = { '01': 'Normal', '02': 'Contingencia', '03': 'N. Credito', '04': 'N. Debito' };

    document.getElementById('viewInvoiceDocument').innerHTML = `
        <div class="doc-header">
            <div class="doc-header-left">
                <div class="doc-logo">${escapeHtml((invoice.invoice_number || 'FE').split('-')[0])}</div>
                <div class="doc-company">
                    <h2>${escapeHtml(state.settings.company_name || 'FacturaPro')}</h2>
                    <p>${escapeHtml(state.settings.company_ruc || 'R.U.C. 8-888-888 DV 12')}</p>
                    <p>${escapeHtml(state.settings.company_address || 'Panama, Republica de Panama')}</p>
                    <p>${escapeHtml(state.settings.company_phone || '')}</p>
                </div>
            </div>
            <div class="doc-header-right">
                <div class="doc-title-badge">FACTURA ELECTRONICA</div>
                <div class="doc-info-grid">
                    <span>No. Factura</span><strong>${escapeHtml(invoice.invoice_number)}</strong>
                    <span>Fecha Emision</span><strong>${escapeHtml(invoice.issue_date)}</strong>
                    <span>Tipo Emision</span><strong>${escapeHtml(tipoEmisionLabels[invoice.tipo_emision] || invoice.tipo_emision || 'Normal')}</strong>
                    <span>Condicion</span><strong>Contado</strong>
                    <span>Estado</span><strong>${escapeHtml(statusLabel)}</strong>
                </div>
            </div>
        </div>

        <div class="doc-section-row">
            <div class="doc-client-box">
                <div class="doc-section-title">Datos del Cliente</div>
                <div class="doc-client-grid">
                    <span>Nombre</span><p>${escapeHtml(invoice.client_name || 'N/A')}</p>
                    <span>RUC</span><p>${escapeHtml(invoice.ruc || 'N/A')}</p>
                    <span>Direccion</span><p>${escapeHtml(invoice.address || 'N/A')}</p>
                </div>
            </div>
            <div class="doc-contact-box">
                <div class="doc-section-title">Contacto</div>
                <div class="doc-client-grid">
                    <span>Telefono</span><p>${escapeHtml(invoice.phone || 'N/A')}</p>
                    <span>Correo</span><p>${escapeHtml(invoice.email || 'N/A')}</p>
                </div>
            </div>
        </div>

        <table class="doc-table">
            <thead>
                <tr>
                    <th class="num">#</th>
                    <th>Codigo</th>
                    <th>Descripcion</th>
                    <th class="num">Cant.</th>
                    <th class="num">P. Unitario</th>
                    <th class="num">Dto. %</th>
                    <th class="num">ITBMS</th>
                    <th class="num">Subtotal</th>
                </tr>
            </thead>
            <tbody>${rows || '<tr><td colspan="8" style="text-align:center">Sin productos</td></tr>'}</tbody>
        </table>

        <div class="doc-bottom-row">
            <div class="doc-notes">
                <div class="doc-section-title">Notas / Observaciones</div>
                <p>${escapeHtml(invoice.notes || 'Sin notas.')}</p>
            </div>
            <div class="doc-totals">
                <div class="doc-total-row"><span>Subtotal</span><strong>${money.format(Number(invoice.subtotal))}</strong></div>
                <div class="doc-total-row"><span>Descuento</span><strong>${money.format(Number(invoice.descuento || 0))}</strong></div>
                <div class="doc-total-row"><span>ITBMS (7%)</span><strong>${money.format(Number(invoice.tax))}</strong></div>
                <div class="doc-total-row final"><span>TOTAL</span><strong>${money.format(Number(invoice.total))}</strong></div>
            </div>
        </div>

        <div class="doc-cufe-section" style="display:flex; gap:16px; align-items:flex-start;">
            <div style="flex:1;">
                <div class="doc-cufe-line"></div>
                <p class="cufe-label">CUFE (Codigo Unico de Validacion Electronica)</p>
                <p class="cufe-hash" style="font-size:9px; word-break:break-all;">${escapeHtml(cufe)}</p>
                <p class="cufe-date">Fecha de generacion: ${escapeHtml(invoice.issue_date || '')} T${invoice.created_at ? new Date(invoice.created_at).toLocaleTimeString('es-PA') : ''}</p>
            </div>
            <div id="viewInvoiceQrCode" style="width:100px;height:100px;background:#f0f0f0;display:flex;align-items:center;justify-content:center;border:1px solid #ddd;">
                <span style="color:#999;font-size:10px;">QR</span>
            </div>
        </div>

        <div class="doc-footer-bar">
            <p>${escapeHtml(state.settings.company_name || 'FacturaPro')} - Sistema de Facturacion Electronica</p>
            <p>Documento generado automaticamente por el sistema. Este documento no requiere firma.</p>
        </div>
    `;

    // Load QR code
    if (qrPath) {
        fetch(API + '/invoices/qr&id=' + id)
            .then(r => r.ok ? r.text() : null)
            .then(svg => {
                if (svg) {
                    const qrDiv = document.getElementById('viewInvoiceQrCode');
                    if (qrDiv) qrDiv.innerHTML = svg;
                }
            })
            .catch(() => {});
    } else {
        const qrData = `${state.settings.company_ruc || ''}|${invoice.invoice_number || ''}|${invoice.issue_date || ''}|${Number(invoice.total).toFixed(2)}`;
        fetch(API + '/invoices/qr-data', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': state.csrfToken },
            body: JSON.stringify({ data: qrData })
        })
        .then(r => r.ok ? r.text() : null)
        .then(svg => {
            if (svg) {
                const qrDiv = document.getElementById('viewInvoiceQrCode');
                if (qrDiv) qrDiv.innerHTML = svg;
            }
        })
        .catch(() => {});
    }

    document.getElementById('viewInvoiceModal').classList.add('open');
}

function invoiceTable(invoices) {
    const tipoEmisionLabels = { '01': 'Normal', '02': 'Contingencia', '03': 'N. Credito', '04': 'N. Debito' };

    return `
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>No. Factura</th>
                        <th>Cliente</th>
                        <th>Fecha</th>
                        <th>Emision</th>
                        <th>Estado</th>
                        <th>Total</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    ${invoices.map(invoice => `
                        <tr>
                            <td><strong>${escapeHtml(invoice.invoice_number)}</strong></td>
                            <td>${escapeHtml(invoice.client_name)}</td>
                            <td>${escapeHtml(invoice.issue_date)}</td>
                            <td>${escapeHtml(tipoEmisionLabels[invoice.tipo_emision] || invoice.tipo_emision || 'Normal')}</td>
                            <td>${statusBadge(invoice.status, invoice.status_label)}</td>
                            <td><strong>${money.format(Number(invoice.total))}</strong></td>
                            <td class="row-actions">
                                <button class="secondary-button view-invoice-btn" type="button" title="Ver factura" data-view-invoice-id="${invoice.id}">
                                    ${icons.eye} Ver
                                </button>
                            </td>
                        </tr>
                    `).join('') || '<tr><td colspan="7">Sin facturas registradas.</td></tr>'}
                </tbody>
            </table>
        </div>
    `;
}

function statusBadge(status, label) {
    const statusMap = {
        emitido: 'emitido',
        pagado: 'pagado',
        pending: 'pending',
        borrador: 'borrador',
        cancelado: 'cancelado',
        active: 'active',
        inactive: 'inactive',
    };
    const className = statusMap[status] || 'draft';
    return `<span class="status-pill ${className}"><i></i>${escapeHtml(label || status)}</span>`;
}

/* ============================================
   CLIENTS VIEW
   ============================================ */
function renderClientsView() {
    const editing = state.clients.find(client => Number(client.id) === Number(state.editingClientId));
    const { page, perPage } = state.pagination.clients;
    const totalPages = Math.ceil(state.clients.length / perPage);
    const paginatedClients = state.clients.slice((page - 1) * perPage, page * perPage);
    const start = (page - 1) * perPage + 1;
    const end = Math.min(page * perPage, state.clients.length);

    document.getElementById('view-clients').innerHTML = `
        ${pageHeader('Gestion de Clientes', 'Administra el directorio de clientes para facturacion y seguimiento.',
            state.returnToInvoice ? '<button class="secondary-button" type="button" id="backToInvoiceBtn">← Volver a la factura</button>' : '')}
        <section class="split-grid">
            <form class="surface entity-form animate-fade-in-up" id="clientForm">
                <h3>${editing ? 'Actualizar Cliente' : 'Agregar Cliente'}</h3>
                <input name="name" placeholder="Nombre comercial" value="${escapeHtml(editing?.name || '')}" required>
                <input name="ruc" placeholder="R.U.C." value="${escapeHtml(editing?.ruc || '')}" required>
                <input name="dv" placeholder="DV (Digito Verificador)" value="${escapeHtml(editing?.dv || '')}" maxlength="2">
                <select name="tipo_receptor">
                    <option value="01" ${editing?.tipo_receptor === '01' ? 'selected' : ''}>01 - Persona Juridica</option>
                    <option value="02" ${editing?.tipo_receptor === '02' ? 'selected' : ''}>02 - Persona Natural</option>
                    <option value="03" ${editing?.tipo_receptor === '03' ? 'selected' : ''}>03 - Persona Juridica Extranjera</option>
                    <option value="04" ${editing?.tipo_receptor === '04' ? 'selected' : ''}>04 - Persona Natural Extranjera</option>
                </select>
                <input name="email" type="email" placeholder="Correo de facturacion" value="${escapeHtml(editing?.email || '')}" required>
                <input name="phone" placeholder="Telefono" value="${escapeHtml(editing?.phone || '')}" required>
                <input name="address" placeholder="Direccion fiscal" value="${escapeHtml(editing?.address || '')}" required>
                <div class="form-actions">
                    <button class="primary-button" type="submit">
                        ${icons.save} ${editing ? 'Actualizar Cliente' : 'Guardar Cliente'}
                    </button>
                    ${editing ? '<button class="ghost-button" type="button" id="cancelClientEdit">Cancelar</button>' : ''}
                </div>
            </form>
            <section class="surface animate-fade-in-up">
                <h3>Clientes Registrados</h3>
                ${state.clients.length > 0 ? `
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Cliente</th>
                                    <th>RUC</th>
                                    <th>Email</th>
                                    <th>Telefono</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${paginatedClients.map(client => `
                                    <tr>
                                        <td><strong>${escapeHtml(client.name)}</strong></td>
                                        <td>${escapeHtml(client.ruc)}</td>
                                        <td>${escapeHtml(client.email)}</td>
                                        <td>${escapeHtml(client.phone)}</td>
                                        <td class="row-actions">
                                            <button class="secondary-button" type="button" data-edit-client="${client.id}">
                                                ${icons.edit} Editar
                                            </button>
                                            <button class="danger-button" type="button" data-delete-client="${client.id}">
                                                ${icons.trash} Eliminar
                                            </button>
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                    <div class="pagination">
                        <span>Mostrando ${start} a ${end} de ${state.clients.length} clientes</span>
                        <div class="pagination-buttons">
                            <button ${page <= 1 ? 'disabled' : ''} onclick="changePagination('clients', ${page - 1})">
                                ${icons.chevronLeft}
                            </button>
                            ${Array.from({ length: totalPages }, (_, i) => `
                                <button class="${page === i + 1 ? 'active' : ''}" onclick="changePagination('clients', ${i + 1})">${i + 1}</button>
                            `).join('')}
                            <button ${page >= totalPages ? 'disabled' : ''} onclick="changePagination('clients', ${page + 1})">
                                ${icons.chevronRight}
                            </button>
                        </div>
                    </div>
                ` : emptyState(emptyIcons.clients, 'Sin clientes registrados', 'Agregue su primer cliente para comenzar a facturar.')}
            </section>
        </section>
    `;
    document.getElementById('clientForm').addEventListener('submit', submitClient);
    document.getElementById('backToInvoiceBtn')?.addEventListener('click', () => backToInvoice());
    document.getElementById('cancelClientEdit')?.addEventListener('click', () => {
        state.editingClientId = null;
        renderClientsView();
    });
    bindEntityActions('client');
}

async function submitClient(event) {
    event.preventDefault();
    const payload = Object.fromEntries(new FormData(event.currentTarget));
    const submitBtn = event.currentTarget.querySelector('button[type="submit"]');
    showLoading(submitBtn, 'Guardando...');
    try {
        const isNew = !state.editingClientId;
        const response = isNew
            ? await apiPost('/clients', payload)
            : await apiPut(`/clients&id=${state.editingClientId}`, payload);
        state.editingClientId = null;
        state.clients = (await apiGet('/clients')).data || [];
        renderClients();
        toast('Cliente guardado correctamente.');
        if (isNew && state.returnToInvoice) {
            backToInvoice(response.data?.id);
        } else {
            renderClientsView();
        }
    } catch (error) {
        toast(error.message, 'error');
    } finally {
        hideLoading(submitBtn);
    }
}

/* ============================================
   PRODUCTS VIEW
   ============================================ */
function renderProductsView() {
    const editing = state.products.find(product => Number(product.id) === Number(state.editingProductId));
    const { page, perPage } = state.pagination.products;
    const totalPages = Math.ceil(state.products.length / perPage);
    const paginatedProducts = state.products.slice((page - 1) * perPage, page * perPage);
    const start = (page - 1) * perPage + 1;
    const end = Math.min(page * perPage, state.products.length);

    document.getElementById('view-products').innerHTML = `
        ${pageHeader('Gestion de Productos', 'Administra productos y servicios disponibles para facturar.')}
        <section class="split-grid">
            <form class="surface entity-form animate-fade-in-up" id="productForm">
                <h3>${editing ? 'Actualizar Producto' : 'Agregar Producto'}</h3>
                <input name="code" placeholder="Codigo" value="${escapeHtml(editing?.code || '')}" required>
                <input name="name" placeholder="Nombre" value="${escapeHtml(editing?.name || '')}" required>
                <input name="description" placeholder="Descripcion" value="${escapeHtml(editing?.description || '')}" required>
                <input name="price" type="number" min="0" step="0.01" placeholder="Precio" value="${escapeHtml(editing?.price || '')}" required>
                <input name="stock" type="number" min="0" step="1" placeholder="Stock" value="${escapeHtml(editing?.stock ?? '')}" required>
                <label class="check-row"><input name="active" type="checkbox" ${!editing || Number(editing.active) === 1 ? 'checked' : ''}> Activo</label>
                <div class="form-actions">
                    <button class="primary-button" type="submit">
                        ${icons.save} ${editing ? 'Actualizar Producto' : 'Guardar Producto'}
                    </button>
                    ${editing ? '<button class="ghost-button" type="button" id="cancelProductEdit">Cancelar</button>' : ''}
                </div>
            </form>
            <section class="surface animate-fade-in-up">
                <h3>Catalogo de Productos</h3>
                ${state.products.length > 0 ? `
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Codigo</th>
                                    <th>Producto</th>
                                    <th>Descripcion</th>
                                    <th>Precio</th>
                                    <th>Stock</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${paginatedProducts.map(product => `
                                    <tr>
                                        <td><strong>${escapeHtml(product.code)}</strong></td>
                                        <td>${escapeHtml(product.name)}</td>
                                        <td>${escapeHtml(product.description)}</td>
                                        <td>${money.format(Number(product.price))}</td>
                                        <td>${escapeHtml(product.stock ?? 0)}</td>
                                        <td>${Number(product.active) === 1 ? statusBadge('active', 'Activo') : statusBadge('inactive', 'Inactivo')}</td>
                                        <td class="row-actions">
                                            <button class="secondary-button" type="button" data-edit-product="${product.id}">
                                                ${icons.edit} Editar
                                            </button>
                                            <button class="danger-button" type="button" data-delete-product="${product.id}">
                                                ${icons.trash} Eliminar
                                            </button>
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                    <div class="pagination">
                        <span>Mostrando ${start} a ${end} de ${state.products.length} productos</span>
                        <div class="pagination-buttons">
                            <button ${page <= 1 ? 'disabled' : ''} onclick="changePagination('products', ${page - 1})">
                                ${icons.chevronLeft}
                            </button>
                            ${Array.from({ length: totalPages }, (_, i) => `
                                <button class="${page === i + 1 ? 'active' : ''}" onclick="changePagination('products', ${i + 1})">${i + 1}</button>
                            `).join('')}
                            <button ${page >= totalPages ? 'disabled' : ''} onclick="changePagination('products', ${page + 1})">
                                ${icons.chevronRight}
                            </button>
                        </div>
                    </div>
                ` : emptyState(emptyIcons.products, 'Sin productos', 'Agregue su primer producto al catalogo para comenzar a facturar.')}
            </section>
        </section>
    `;
    document.getElementById('productForm').addEventListener('submit', submitProduct);
    document.getElementById('cancelProductEdit')?.addEventListener('click', () => {
        state.editingProductId = null;
        renderProductsView();
    });
    bindEntityActions('product');
}

async function submitProduct(event) {
    event.preventDefault();
    const payload = Object.fromEntries(new FormData(event.currentTarget));
    payload.active = event.currentTarget.querySelector('[name="active"]').checked ? 1 : 0;
    const submitBtn = event.currentTarget.querySelector('button[type="submit"]');
    showLoading(submitBtn, 'Guardando...');
    try {
        if (state.editingProductId) {
            await apiPut(`/products&id=${state.editingProductId}`, payload);
        } else {
            await apiPost('/products', payload);
        }
        state.editingProductId = null;
        state.products = (await apiGet('/products')).data || [];
        renderProductOptions();
        renderProductsView();
        toast('Producto guardado correctamente.');
    } catch (error) {
        toast(error.message, 'error');
    } finally {
        hideLoading(submitBtn);
    }
}

/* ============================================
   REPORTS VIEW
   ============================================ */
function renderReportsView() {
    const totalSales = state.invoices.reduce((sum, invoice) => sum + Number(invoice.total), 0);
    const topProducts = state.products.slice(0, 4);
    const topClients = state.clients.slice(0, 4);
    const { page, perPage } = state.pagination.reports;
    const totalPages = Math.ceil(state.invoices.length / perPage);
    const paginatedInvoices = state.invoices.slice((page - 1) * perPage, page * perPage);
    const start = (page - 1) * perPage + 1;
    const end = Math.min(page * perPage, state.invoices.length);

    renderReportsContent(totalSales, topProducts, topClients, paginatedInvoices, start, end, page, totalPages);
    document.getElementById('exportExcelBtn').addEventListener('click', exportReportExcel);
    document.getElementById('exportPdfBtn').addEventListener('click', exportReportPdf);
    bindViewInvoiceButtons();
    rebindViewButtons();
}

function renderReportsContent(totalSales, topProducts, topClients, paginatedInvoices, start, end, page, totalPages) {
    document.getElementById('view-reports').innerHTML = `
        ${pageHeader('Reportes de Ventas', 'Indicadores de facturacion, clientes frecuentes y productos top.', `
            <div class="actions">
                <button class="secondary-button" id="exportExcelBtn" type="button">
                    ${icons.download} Exportar Excel
                </button>
                <button class="primary-button" id="exportPdfBtn" type="button">
                    ${icons.print} Exportar PDF
                </button>
            </div>
        `)}
        <section class="metric-grid">
            <article class="metric-card blue animate-fade-in-up stagger-1">
                <span>Ingresos</span>
                <strong>${money.format(totalSales)}</strong>
                <small>periodo actual</small>
            </article>
            <article class="metric-card green animate-fade-in-up stagger-2">
                <span>Ticket Promedio</span>
                <strong>${money.format(totalSales / Math.max(state.invoices.length, 1))}</strong>
                <small>por factura</small>
            </article>
            <article class="metric-card yellow animate-fade-in-up stagger-3">
                <span>ITBMS Recaudado</span>
                <strong>${money.format(state.invoices.reduce((sum, i) => sum + Number(i.tax), 0))}</strong>
                <small>7%</small>
            </article>
            <article class="metric-card red animate-fade-in-up stagger-4">
                <span>Facturas</span>
                <strong>${state.invoices.length}</strong>
                <small>emitidas</small>
            </article>
        </section>
        <section class="dashboard-grid">
            <div class="surface animate-fade-in-up">
                <h3>Productos Top</h3>
                <div class="rank-list">
                    ${topProducts.length > 0 ? topProducts.map((p, i) => `
                        <p>
                            <strong>${i + 1}. ${escapeHtml(p.name)}</strong>
                            <span>${money.format(Number(p.price))}</span>
                        </p>
                    `).join('') : '<p style="text-align:center;color:var(--subtle);padding:16px 0;">Sin productos registrados</p>'}
                </div>
            </div>
            <div class="surface animate-fade-in-up">
                <h3>Clientes Frecuentes</h3>
                <div class="rank-list">
                    ${topClients.length > 0 ? topClients.map((c, i) => `
                        <p>
                            <strong>${i + 1}. ${escapeHtml(c.name)}</strong>
                            <span>${escapeHtml(c.ruc)}</span>
                        </p>
                    `).join('') : '<p style="text-align:center;color:var(--subtle);padding:16px 0;">Sin clientes registrados</p>'}
                </div>
            </div>
        </section>
        <section class="dashboard-grid">
            <div class="surface animate-fade-in-up">
                <h3>Distribucion por Metodo de Pago</h3>
                <div class="donut-chart-container">
                    <svg class="donut-chart" viewBox="0 0 36 36">
                        <circle cx="18" cy="18" r="15.915" fill="transparent" stroke="#00236f" stroke-width="3" stroke-dasharray="65 35" stroke-dashoffset="25"/>
                        <circle cx="18" cy="18" r="15.915" fill="transparent" stroke="#16a34a" stroke-width="3" stroke-dasharray="25 75" stroke-dashoffset="60"/>
                        <circle cx="18" cy="18" r="15.915" fill="transparent" stroke="#ca8a04" stroke-width="3" stroke-dasharray="10 90" stroke-dashoffset="85"/>
                    </svg>
                    <div class="donut-legend">
                        <div class="donut-legend-item">
                            <span class="donut-legend-color" style="background: #00236f"></span>
                            <span>Efectivo (65%)</span>
                        </div>
                        <div class="donut-legend-item">
                            <span class="donut-legend-color" style="background: #16a34a"></span>
                            <span>Tarjeta (25%)</span>
                        </div>
                        <div class="donut-legend-item">
                            <span class="donut-legend-color" style="background: #ca8a04"></span>
                            <span>Transferencia (10%)</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="surface animate-fade-in-up">
                <h3>Resumen de Pagos</h3>
                <div class="rank-list">
                    <p><strong>Pagadas</strong><span>${state.invoices.filter(i => i.status === 'emitido').length} facturas</span></p>
                    <p><strong>Pendientes</strong><span>${state.invoices.filter(i => i.status === 'borrador').length} facturas</span></p>
                    <p><strong>Anuladas</strong><span>${state.invoices.filter(i => i.status === 'cancelado').length} facturas</span></p>
                </div>
            </div>
        </section>
        <section class="surface animate-fade-in-up">
            <h3>Todas las Facturas</h3>
            ${state.invoices.length > 0 ? `
                ${invoiceTable(paginatedInvoices)}
                <div class="pagination">
                    <span>Mostrando ${start} a ${end} de ${state.invoices.length} facturas</span>
                    <div class="pagination-buttons">
                        <button ${page <= 1 ? 'disabled' : ''} onclick="changePagination('reports', ${page - 1})">
                            ${icons.chevronLeft}
                        </button>
                        ${Array.from({ length: totalPages }, (_, i) => `
                            <button class="${page === i + 1 ? 'active' : ''}" onclick="changePagination('reports', ${i + 1})">${i + 1}</button>
                        `).join('')}
                        <button ${page >= totalPages ? 'disabled' : ''} onclick="changePagination('reports', ${page + 1})">
                            ${icons.chevronRight}
                        </button>
                    </div>
                </div>
            ` : emptyState(emptyIcons.invoices, 'Sin facturas', 'Los reportes se generaran automaticamente cuando cree facturas.')}
        </section>
    `;
}

/* ============================================
   USERS VIEW
   ============================================ */
function renderUsersView() {
    if (!state.currentUser || state.currentUser.role !== 'admin') {
        document.getElementById('view-users').innerHTML = `
            ${pageHeader('Gestion de Usuarios', 'No tiene permisos para acceder a esta seccion.')}
            <section class="surface">
                ${emptyState(emptyIcons.users, 'Acceso restringido', 'Esta seccion es exclusiva para administradores del sistema.')}
            </section>
        `;
        return;
    }

    const editing = state.users.find(user => Number(user.id) === Number(state.editingUserId));
    const { page, perPage } = state.pagination.users;
    const totalPages = Math.ceil(state.users.length / perPage);
    const paginatedUsers = state.users.slice((page - 1) * perPage, page * perPage);
    const start = (page - 1) * perPage + 1;
    const end = Math.min(page * perPage, state.users.length);

    document.getElementById('view-users').innerHTML = `
        ${pageHeader('Gestion de Usuarios', 'Administra accesos del sistema y roles de trabajo.')}
        <section class="split-grid">
            <form class="surface entity-form animate-fade-in-up" id="userForm">
                <h3>${editing ? 'Actualizar Usuario' : 'Crear Usuario'}</h3>
                <input name="name" placeholder="Nombre completo" value="${escapeHtml(editing?.name || '')}" required>
                <input name="email" type="email" placeholder="Correo" value="${escapeHtml(editing?.email || '')}" required>
                <select name="role">
                    <option value="facturador" ${editing?.role === 'facturador' ? 'selected' : ''}>Facturacion</option>
                    <option value="admin" ${editing?.role === 'admin' ? 'selected' : ''}>Administrador</option>
                </select>
                <input name="password" type="password" placeholder="${editing ? 'Nueva contrasena opcional' : 'Contrasena (minimo 6 caracteres)'}" ${editing ? '' : 'required'} minlength="6">
                <div class="form-actions">
                    <button class="primary-button" type="submit">
                        ${icons.save} ${editing ? 'Actualizar Usuario' : 'Guardar Usuario'}
                    </button>
                    ${editing ? '<button class="ghost-button" type="button" id="cancelUserEdit">Cancelar</button>' : ''}
                </div>
            </form>
            <section class="surface animate-fade-in-up">
                <h3>Usuarios Activos</h3>
                ${state.users.length > 0 ? `
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nombre</th>
                                    <th>Email</th>
                                    <th>Rol</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${paginatedUsers.map(user => `
                                    <tr>
                                        <td><strong>${escapeHtml(user.name)}</strong></td>
                                        <td>${escapeHtml(user.email)}</td>
                                        <td>${statusBadge(user.role, user.role === 'admin' ? 'Administrador' : 'Facturacion')}</td>
                                        <td class="row-actions">
                                            <button class="secondary-button" type="button" data-edit-user="${user.id}">
                                                ${icons.edit} Editar
                                            </button>
                                            <button class="danger-button" type="button" data-delete-user="${user.id}">
                                                ${icons.trash} Eliminar
                                            </button>
                                        </td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                    <div class="pagination">
                        <span>Mostrando ${start} a ${end} de ${state.users.length} usuarios</span>
                        <div class="pagination-buttons">
                            <button ${page <= 1 ? 'disabled' : ''} onclick="changePagination('users', ${page - 1})">
                                ${icons.chevronLeft}
                            </button>
                            ${Array.from({ length: totalPages }, (_, i) => `
                                <button class="${page === i + 1 ? 'active' : ''}" onclick="changePagination('users', ${i + 1})">${i + 1}</button>
                            `).join('')}
                            <button ${page >= totalPages ? 'disabled' : ''} onclick="changePagination('users', ${page + 1})">
                                ${icons.chevronRight}
                            </button>
                        </div>
                    </div>
                ` : emptyState(emptyIcons.users, 'Sin usuarios', 'Cree el primer usuario administrador para comenzar.')}
            </section>
        </section>
    `;
    document.getElementById('userForm').addEventListener('submit', submitUser);
    document.getElementById('cancelUserEdit')?.addEventListener('click', () => {
        state.editingUserId = null;
        renderUsersView();
    });
    bindEntityActions('user');
}

async function submitUser(event) {
    event.preventDefault();
    const submitBtn = event.currentTarget.querySelector('button[type="submit"]');
    showLoading(submitBtn, 'Guardando...');
    try {
        const payload = Object.fromEntries(new FormData(event.currentTarget));
        if (state.editingUserId) {
            await apiPut(`/users&id=${state.editingUserId}`, payload);
        } else {
            await apiPost('/users', payload);
        }
        state.editingUserId = null;
        state.users = (await apiGet('/users')).data || [];
        renderUsersView();
        toast('Usuario guardado correctamente.');
    } catch (error) {
        toast(error.message, 'error');
    } finally {
        hideLoading(submitBtn);
    }
}

/* ============================================
   SETTINGS VIEW
   ============================================ */
function renderSettingsView() {
    const tabs = [
        { id: 'general', label: 'General' },
        { id: 'billing', label: 'Facturacion' },
        { id: 'email', label: 'Correo' },
    ];

    document.getElementById('view-settings').innerHTML = `
        ${pageHeader('Configuracion del Sistema', 'Define parametros fiscales, empresa y reglas de facturacion.')}
        <section class="surface animate-fade-in-up">
            <div class="settings-tabs">
                ${tabs.map(tab => `
                    <button type="button" class="settings-tab ${state.settingsTab === tab.id ? 'active' : ''}" onclick="changeSettingsTab('${tab.id}')">
                        ${tab.label}
                    </button>
                `).join('')}
            </div>
            <form class="settings-grid" id="settingsForm">
                ${renderSettingsTabContent()}
                <button class="primary-button" type="submit">
                    ${icons.save} Guardar Configuracion
                </button>
            </form>
        </section>
    `;
    document.getElementById('settingsForm').addEventListener('submit', submitSettings);
}

function changeSettingsTab(tab) {
    state.settingsTab = tab;
    renderSettingsView();
}

function renderSettingsTabContent() {
    switch (state.settingsTab) {
        case 'general':
            return `
                <label class="field">
                    <span>Nombre de Empresa</span>
                    <input name="company_name" value="${escapeHtml(state.settings.company_name || '')}">
                </label>
                <label class="field">
                    <span>RUC Empresa</span>
                    <input name="company_ruc" value="${escapeHtml(state.settings.company_ruc || '')}">
                </label>
                <label class="field">
                    <span>Telefono</span>
                    <input name="company_phone" value="${escapeHtml(state.settings.company_phone || '')}">
                </label>
                <label class="field">
                    <span>Email</span>
                    <input name="company_email" value="${escapeHtml(state.settings.company_email || '')}">
                </label>
                <label class="field full-span">
                    <span>Direccion</span>
                    <input name="company_address" value="${escapeHtml(state.settings.company_address || '')}">
                </label>
            `;
        case 'billing':
            return `
                <label class="field">
                    <span>Prefijo de Factura</span>
                    <input name="invoice_prefix" value="${escapeHtml(state.settings.invoice_prefix || 'FE')}">
                </label>
                <label class="field">
                    <span>Secuencia Actual</span>
                    <input name="invoice_sequence" type="number" value="${escapeHtml(state.settings.invoice_sequence || '1')}">
                </label>
                <label class="field">
                    <span>Tipo de RUC</span>
                    <select name="company_tipo_ruc">
                        <option value="1" ${state.settings.company_tipo_ruc === '1' ? 'selected' : ''}>1 - Persona Natural</option>
                        <option value="2" ${state.settings.company_tipo_ruc === '2' ? 'selected' : ''}>2 - Persona Juridica</option>
                    </select>
                </label>
                <label class="field">
                    <span>DV (Digito Verificador)</span>
                    <input name="company_dv" value="${escapeHtml(state.settings.company_dv || '')}" maxlength="2">
                </label>
                <label class="field">
                    <span>Codigo de Sucursal</span>
                    <input name="company_branch_code" value="${escapeHtml(state.settings.company_branch_code || '0001')}" maxlength="4">
                </label>
                <label class="field">
                    <span>Punto de Facturacion</span>
                    <input name="company_billing_point" value="${escapeHtml(state.settings.company_billing_point || '001')}" maxlength="3">
                </label>
                <label class="field">
                    <span>Provincia</span>
                    <select name="company_provincia">
                        <option value="1" ${state.settings.company_provincia === '1' ? 'selected' : ''}>1 - Panamá</option>
                        <option value="2" ${state.settings.company_provincia === '2' ? 'selected' : ''}>2 - Coclé</option>
                        <option value="3" ${state.settings.company_provincia === '3' ? 'selected' : ''}>3 - Colón</option>
                        <option value="4" ${state.settings.company_provincia === '4' ? 'selected' : ''}>4 - Chiriquí</option>
                        <option value="5" ${state.settings.company_provincia === '5' ? 'selected' : ''}>5 - Darién</option>
                        <option value="6" ${state.settings.company_provincia === '6' ? 'selected' : ''}>6 - Herrera</option>
                        <option value="7" ${state.settings.company_provincia === '7' ? 'selected' : ''}>7 - Los Santos</option>
                        <option value="8" ${state.settings.company_provincia === '8' ? 'selected' : ''}>8 - Veraguas</option>
                        <option value="9" ${state.settings.company_provincia === '9' ? 'selected' : ''}>9 - Comarca Guna Yala</option>
                        <option value="10" ${state.settings.company_provincia === '10' ? 'selected' : ''}>10 - Emberá</option>
                        <option value="11" ${state.settings.company_provincia === '11' ? 'selected' : ''}>11 - Ngäbe-Buglé</option>
                        <option value="12" ${state.settings.company_provincia === '12' ? 'selected' : ''}>12 - Madungandí</option>
                        <option value="13" ${state.settings.company_provincia === '13' ? 'selected' : ''}>13 - Wargandí</option>
                    </select>
                </label>
                <label class="field">
                    <span>Distrito</span>
                    <input name="company_distrito" value="${escapeHtml(state.settings.company_distrito || '1')}" maxlength="2">
                </label>
                <label class="field">
                    <span>Corregimiento</span>
                    <input name="company_corregimiento" value="${escapeHtml(state.settings.company_corregimiento || '1')}" maxlength="2">
                </label>
                <label class="field full-span">
                    <span>Ruta del Certificado Digital (PFX/P12)</span>
                    <input name="company_cert_path" value="${escapeHtml(state.settings.company_cert_path || '')}" placeholder="Ej: /ruta/certificado.pfx">
                </label>
                <label class="field full-span">
                    <span>Contrasena del Certificado</span>
                    <input name="company_cert_pass" type="password" value="${escapeHtml(state.settings.company_cert_pass || '')}" placeholder="Dejar vacio si no aplica">
                </label>
                <label class="field">
                    <span>Impuesto por Defecto (%)</span>
                    <input name="default_tax" type="number" value="${escapeHtml(state.settings.default_tax || '7')}">
                </label>
                <label class="field">
                    <span>Nombre del Impuesto</span>
                    <input name="tax_name" value="${escapeHtml(state.settings.tax_name || 'ITBMS')}">
                </label>
                <label class="field">
                    <span>Incluir Impuesto</span>
                    <select name="tax_included">
                        <option value="0">No incluido en precio</option>
                        <option value="1" ${state.settings.tax_included === '1' ? 'selected' : ''}>Incluido en precio</option>
                    </select>
                </label>
                <label class="field full-span">
                    <span>Terminos y Condiciones por Defecto</span>
                    <textarea name="invoice_terms">${escapeHtml(state.settings.invoice_terms || '')}</textarea>
                </label>
                <label class="check-row full-span">
                    <input name="show_tax_breakdown" type="checkbox" ${state.settings.show_tax_breakdown === '1' ? 'checked' : ''}>
                    Mostrar impuestos desglosados en PDF de factura
                </label>
            `;
        case 'email':
            return `
                <label class="check-row full-span">
                    <input name="mail_smtp" type="checkbox" ${['1','on','true'].includes(state.settings.mail_smtp) ? 'checked' : ''}>
                    Usar SMTP para enviar correos (recomendado para produccion)
                </label>
                <label class="field">
                    <span>Servidor SMTP</span>
                    <input name="mail_host" value="${escapeHtml(state.settings.mail_host || 'smtp.gmail.com')}" placeholder="smtp.gmail.com">
                </label>
                <label class="field">
                    <span>Puerto SMTP</span>
                    <input name="mail_port" type="number" value="${escapeHtml(state.settings.mail_port || '587')}" placeholder="587">
                </label>
                <label class="field">
                    <span>Correo Electronico (Usuario)</span>
                    <input name="mail_username" type="email" value="${escapeHtml(state.settings.mail_username || '')}" placeholder="tu@correo.com">
                </label>
                <label class="field">
                    <span>Contrasena / App Password</span>
                    <input name="mail_password" type="password" value="${escapeHtml(state.settings.mail_password || '')}" placeholder="Tu contrasena o app password">
                </label>
                <label class="field">
                    <span>Correo de Envio (From)</span>
                    <input name="mail_from_email" type="email" value="${escapeHtml(state.settings.mail_from_email || '')}" placeholder="facturas@tuempresa.com">
                </label>
                <label class="field">
                    <span>Nombre del Remitente</span>
                    <input name="mail_from_name" value="${escapeHtml(state.settings.mail_from_name || 'FacturaPro')}" placeholder="FacturaPro">
                </label>
                <div class="full-span" style="background:#eef2ff;border:1px solid #c5c5d3;border-radius:8px;padding:16px;margin-top:8px;">
                    <p style="margin:0;color:#00236f;font-size:13px;font-weight:600;">Configuracion para Gmail</p>
                    <p style="margin:8px 0 0;color:#444651;font-size:12px;">
                        1. Activa la verificacion en 2 pasos en tu cuenta de Google.<br>
                        2. Ve a <strong>Cuentas de Google > Seguridad > Contraseñas de aplicaciones</strong>.<br>
                        3. Genera una contrasena para "FacturaPro" y usala aqui.
                    </p>
                </div>
            `;
        default:
            return '';
    }
}

async function submitSettings(event) {
    event.preventDefault();
    const submitBtn = event.currentTarget.querySelector('button[type="submit"]');
    showLoading(submitBtn, 'Guardando...');
    const payload = Object.fromEntries(new FormData(event.currentTarget));
    payload.show_tax_breakdown = event.currentTarget.querySelector('[name="show_tax_breakdown"]')?.checked ? '1' : '0';
    payload.mail_smtp = event.currentTarget.querySelector('[name="mail_smtp"]')?.checked ? '1' : '0';

    const sensitiveFields = ['mail_password', 'mail_username'];
    for (const key of sensitiveFields) {
        if (payload[key] === '********' || payload[key] === '') {
            delete payload[key];
        }
    }

    try {
        const response = await apiPost('/settings', payload);
        state.settings = response.data || {};
        toast(response.message);
    } catch (error) {
        toast(error.message, 'error');
    } finally {
        hideLoading(submitBtn);
    }
}

/* ============================================
   PROFILE VIEW
   ============================================ */
function renderProfileView() {
    const user = state.currentUser || {};
    const initials = (user.name || 'U').split(' ').map(w => w[0]).join('').substring(0, 2).toUpperCase();

    document.getElementById('view-profile').innerHTML = `
        ${pageHeader('Perfil de Usuario', 'Informacion de cuenta, seguridad y preferencias personales.')}
        <section class="profile-grid">
            <div class="surface profile-card animate-fade-in-up">
                <span class="avatar big">${escapeHtml(initials)}</span>
                <h3>${escapeHtml(user.name || 'Usuario')}</h3>
                <div class="profile-status"><i></i> En linea</div>
                <p class="profile-meta">Rol: ${escapeHtml(user.role || 'N/A')}</p>
                <button class="danger-button" type="button" id="logoutBtn">
                    ${icons.x} Cerrar Sesion
                </button>
            </div>
            <div class="surface animate-fade-in-up">
                <h3>Informacion Personal</h3>
                <form class="settings-grid" id="profileForm">
                    <label class="field">
                        <span>Nombre</span>
                        <input value="${escapeHtml(user.name || '')}" disabled>
                    </label>
                    <label class="field">
                        <span>Correo</span>
                        <input value="${escapeHtml(user.email || '')}" disabled>
                    </label>
                    <label class="field">
                        <span>Rol</span>
                        <input value="${escapeHtml(user.role === 'admin' ? 'Administrador' : 'Facturacion')}" disabled>
                    </label>
                </form>
            </div>
        </section>
    `;
    document.getElementById('logoutBtn').addEventListener('click', logout);
}

function logout() {
    handleLogout();
}

/* ============================================
   INVOICE HELPERS
   ============================================ */
function renderClients() {
    const select = document.getElementById('clientSelect');
    const selected = select.value;
    select.innerHTML = '<option value="">Seleccione un cliente registrado...</option>';
    state.clients.forEach(client => select.append(new Option(client.name, client.id)));
    select.value = selected; // conserva la seleccion; si el cliente ya no existe queda vacio
}

// Regresa a la factura en curso (sus items siguen en state.items) y, si se indica, selecciona el cliente
function backToInvoice(clientId = null) {
    state.returnToInvoice = false;
    showView('invoice');
    if (clientId) {
        document.getElementById('clientSelect').value = String(clientId);
    }
}

function renderProductOptions() {
    const search = document.getElementById('productSearch')?.value?.toLowerCase() || '';
    const select = document.getElementById('productSelect');
    if (!select) return;
    const products = state.products.filter(product => {
        return product.name.toLowerCase().includes(search) || product.code.toLowerCase().includes(search);
    });
    select.innerHTML = '';
    products.forEach(product => select.append(new Option(`${product.code} - ${product.name}`, product.id)));
}

function seedDemoItems() {
    if (state.items.length || state.products.length < 2) {
        return;
    }
    state.items = [itemFromProduct(state.products[0], 12), itemFromProduct(state.products[1], 1)];
}

function addSelectedProduct() {
    const id = Number(document.getElementById('productSelect').value);
    const product = state.products.find(item => Number(item.id) === id);
    if (!product) {
        toast('Seleccione un producto valido.');
        return;
    }

    if (Number(product.stock) <= 0) {
        toast(`El producto ${product.name} no tiene stock disponible.`);
        return;
    }

    const existing = state.items.find(item => Number(item.product_id) === id);
    if (existing) {
        if (existing.quantity + 1 > Number(product.stock)) {
            toast(`Stock insuficiente para ${product.name}. Disponible: ${product.stock}.`);
            return;
        }
        existing.quantity += 1;
    } else {
        state.items.push(itemFromProduct(product, 1));
    }
    renderItems();
}

function itemFromProduct(product, quantity) {
    return {
        product_id: Number(product.id),
        code: product.code,
        name: product.name,
        description: product.description,
        quantity,
        unit_price: Number(product.price),
        stock: Number(product.stock),
    };
}

function renderItems() {
    const body = document.getElementById('itemsBody');
    body.innerHTML = '';
    if (!state.items.length) {
        body.innerHTML = '<tr><td colspan="7">Agregue productos o servicios para calcular la factura.</td></tr>';
        renderTotals();
        return;
    }
    state.items.forEach((item, index) => {
        const descuentoPct = item.descuento_pct || 0;
        const lineSubtotal = item.quantity * item.unit_price;
        const descuentoMonto = lineSubtotal * (descuentoPct / 100);
        const netoItem = lineSubtotal - descuentoMonto;
        const itbmsValor = netoItem * 0.07;

        const row = document.createElement('tr');
        row.innerHTML = `
            <td>
                <div class="product-title">${escapeHtml(item.name)}</div>
                <div class="product-meta">${escapeHtml(item.code)} - Stock: ${escapeHtml(item.stock ?? 0)}</div>
            </td>
            <td><input type="number" min="1" max="${item.stock}" value="${item.quantity}" data-field="quantity" data-index="${index}"></td>
            <td><input type="number" min="0" step="0.01" value="${item.unit_price.toFixed(2)}" data-field="unit_price" data-index="${index}" readonly></td>
            <td><input type="number" min="0" max="100" step="0.01" value="${descuentoPct}" data-field="descuento_pct" data-index="${index}"></td>
            <td class="num">${money.format(itbmsValor)}</td>
            <td class="num">${money.format(netoItem)}</td>
            <td><button class="remove-button" type="button" data-remove="${index}" title="Eliminar">${icons.x}</button></td>
        `;
        body.append(row);
    });
    body.querySelectorAll('input').forEach(input => input.addEventListener('change', updateItem));
    body.querySelectorAll('[data-remove]').forEach(button => {
        button.addEventListener('click', event => {
            state.items.splice(Number(event.currentTarget.dataset.remove), 1);
            renderItems();
        });
    });
    renderTotals();
}

function updateItem(event) {
    const index = Number(event.target.dataset.index);
    const field = event.target.dataset.field;
    let value = Number(event.target.value);

    if (field === 'quantity') {
        const quantity = Math.floor(value);
        if (!(quantity >= 1)) {
            toast('La cantidad minima es 1. Se ajusto a 1.', 'warning');
        } else if (quantity !== value) {
            toast(`La cantidad debe ser entera: ${value} se ajusto a ${quantity}.`, 'warning');
        }
        value = quantity >= 1 ? quantity : 1;
    }

    if (field === 'descuento_pct') {
        const pct = clampPercent(value);
        if (pct !== value) {
            toast('El descuento debe estar entre 0 y 100.', 'warning');
        }
        value = pct;
    }

    if (field === 'quantity' && value > Number(state.items[index].stock)) {
        toast(`Stock insuficiente para ${state.items[index].name}. Disponible: ${state.items[index].stock}.`);
        event.target.value = state.items[index].stock;
        state.items[index][field] = Number(state.items[index].stock);
        renderItems();
        return;
    }

    state.items[index][field] = value;
    renderItems();
}

function totals() {
    let subtotalBruto = 0;
    let descuentoItems = 0;
    for (const item of state.items) {
        const lineSubtotal = item.quantity * item.unit_price;
        const descuentoPct = item.descuento_pct || 0;
        const descuento = lineSubtotal * (descuentoPct / 100);
        subtotalBruto += lineSubtotal;
        descuentoItems += descuento;
    }
    const subtotal = subtotalBruto - descuentoItems;
    const descuentoGlobalPct = clampPercent(document.getElementById('descuentoGlobal')?.value || 0);
    const descuentoGlobalMonto = subtotal * (descuentoGlobalPct / 100);
    const subtotalNeto = subtotal - descuentoGlobalMonto;
    const tax = subtotalNeto * 0.07;
    const descuentoTotal = descuentoItems + descuentoGlobalMonto;
    return { subtotal: subtotalBruto, descuento: descuentoTotal, tax, total: subtotalNeto + tax };
}

function renderTotals() {
    const result = totals();
    document.getElementById('subtotal').textContent = money.format(result.subtotal);
    document.getElementById('discount').textContent = money.format(result.descuento);
    document.getElementById('tax').textContent = money.format(result.tax);
    document.getElementById('total').textContent = money.format(result.total);
}

function invoicePayload(status = 'borrador') {
    return {
        client_id: Number(document.getElementById('clientSelect').value),
        issue_date: document.getElementById('issueDate').value,
        tipo_documento: '01',
        tipo_emision: document.getElementById('tipoEmision').value,
        billing_point: document.getElementById('billingPoint').value || '001',
        condicion_pago: document.getElementById('condicionPago').value,
        metodo_pago: document.getElementById('metodoPago').value,
        descuento_global: Number(document.getElementById('descuentoGlobal').value || 0),
        observaciones: document.getElementById('notes').value,
        status,
        items: state.items.map(item => ({
            product_id: item.product_id,
            quantity: item.quantity,
            unit_price: item.unit_price,
            descuento_pct: item.descuento_pct || 0,
        })),
    };
}

async function submitInvoice() {
    const stockError = validateInvoiceStock();
    if (stockError) {
        toast(stockError, 'error');
        return;
    }

    const submitBtn = document.querySelector('#invoiceForm button[type="submit"]');
    const saveBtn = document.getElementById('saveFromPreview');
    showLoading(submitBtn, 'Procesando...');
    showLoading(saveBtn, 'Procesando...');

    try {
        const data = await apiPost('/invoices', invoicePayload('emitido'));
        document.getElementById('previewModal').classList.remove('open');

        const [invoicesRes, productsRes] = await Promise.all([
            apiGet('/invoices'),
            apiGet('/products'),
        ]);
        state.invoices = invoicesRes.data || [];
        state.products = productsRes.data || [];
        renderProductOptions();
        refreshNextInvoiceNumber();

        if (data.email_sent) {
            toast('Factura guardada y enviada por correo electronico al cliente.');
        } else {
            toast(data.message || 'Factura guardada correctamente.');
        }

        showView('history');
    } catch (error) {
        toast(error.message, 'error');
    } finally {
        hideLoading(submitBtn);
        hideLoading(saveBtn);
    }
}

function validateInvoiceStock() {
    const requested = {};
    for (const item of state.items) {
        requested[item.product_id] = (requested[item.product_id] || 0) + Number(item.quantity);
    }

    for (const [productId, quantity] of Object.entries(requested)) {
        const product = state.products.find(item => Number(item.id) === Number(productId));
        if (!product || Number(product.stock) <= 0) {
            return `El producto ${product?.name || 'seleccionado'} no tiene stock disponible.`;
        }

        if (Number(product.stock) < quantity) {
            return `Stock insuficiente para ${product.name}. Disponible: ${product.stock}, solicitado: ${quantity}.`;
        }
    }

    return null;
}

function renderPreview() {
    const client = state.clients.find(item => Number(item.id) === Number(document.getElementById('clientSelect').value));
    const result = totals();
    const cufe = cryptoRandom();
    const invoiceNumber = state.nextInvoiceNumber || 'Borrador';
    const rows = state.items.map((item, idx) => {
        const descuentoPct = item.descuento_pct || 0;
        const lineSubtotal = item.quantity * item.unit_price;
        const descuentoMonto = lineSubtotal * (descuentoPct / 100);
        const netoItem = lineSubtotal - descuentoMonto;
        const itbmsValor = netoItem * 0.07;
        return `
        <tr>
            <td class="num">${idx + 1}</td>
            <td>${escapeHtml(item.code)}</td>
            <td>${escapeHtml(item.name)}</td>
            <td class="num">${item.quantity}</td>
            <td class="num">${money.format(item.unit_price)}</td>
            <td class="num">${descuentoPct > 0 ? descuentoPct + '%' : '-'}</td>
            <td class="num">${money.format(itbmsValor)}</td>
            <td class="num">${money.format(netoItem)}</td>
        </tr>
    `}).join('');

    document.getElementById('documentPreview').innerHTML = `
        <div class="doc-header">
            <div class="doc-header-left">
                <div class="doc-logo">${escapeHtml(state.settings.invoice_prefix || 'FE')}</div>
                <div class="doc-company">
                    <h2>${escapeHtml(state.settings.company_name || 'FacturaPro')}</h2>
                    <p>${escapeHtml(state.settings.company_ruc || 'R.U.C. 8-888-888 DV 12')}</p>
                    <p>${escapeHtml(state.settings.company_address || 'Panama, Republica de Panama')}</p>
                    <p>${escapeHtml(state.settings.company_phone || '')}</p>
                </div>
            </div>
            <div class="doc-header-right">
                <div class="doc-title-badge">FACTURA ELECTRONICA</div>
                <div class="doc-info-grid">
                    <span>No. Factura</span><strong>${escapeHtml(invoiceNumber)}</strong>
                    <span>Fecha Emision</span><strong>${escapeHtml(document.getElementById('issueDate').value)}</strong>
                    <span>Condicion</span><strong>Contado</strong>
                    <span>Estado</span><strong>Emitida</strong>
                </div>
            </div>
        </div>

        <div class="doc-section-row">
            <div class="doc-client-box">
                <div class="doc-section-title">Datos del Cliente</div>
                <div class="doc-client-grid">
                    <span>Nombre</span><p>${escapeHtml(client?.name || 'Sin cliente seleccionado')}</p>
                    <span>RUC</span><p>${escapeHtml(client?.ruc || 'N/A')}</p>
                    <span>Direccion</span><p>${escapeHtml(client?.address || 'N/A')}</p>
                </div>
            </div>
            <div class="doc-contact-box">
                <div class="doc-section-title">Contacto</div>
                <div class="doc-client-grid">
                    <span>Telefono</span><p>${escapeHtml(client?.phone || 'N/A')}</p>
                    <span>Correo</span><p>${escapeHtml(client?.email || 'N/A')}</p>
                </div>
            </div>
        </div>

        <table class="doc-table">
            <thead>
                <tr>
                    <th class="num">#</th>
                    <th>Codigo</th>
                    <th>Descripcion</th>
                    <th class="num">Cant.</th>
                    <th class="num">P. Unitario</th>
                    <th class="num">Dto. %</th>
                    <th class="num">ITBMS</th>
                    <th class="num">Subtotal</th>
                </tr>
            </thead>
            <tbody>${rows || '<tr><td colspan="8" style="text-align:center">Sin productos</td></tr>'}</tbody>
        </table>

        <div class="doc-bottom-row">
            <div class="doc-notes">
                <div class="doc-section-title">Notas / Observaciones</div>
                <p>${escapeHtml(document.getElementById('notes').value || 'Sin notas.')}</p>
            </div>
            <div class="doc-totals">
                <div class="doc-total-row"><span>Subtotal</span><strong>${money.format(result.subtotal)}</strong></div>
                <div class="doc-total-row"><span>Descuento</span><strong>${money.format(result.descuento)}</strong></div>
                <div class="doc-total-row"><span>ITBMS (7%)</span><strong>${money.format(result.tax)}</strong></div>
                <div class="doc-total-row final"><span>TOTAL</span><strong>${money.format(result.total)}</strong></div>
            </div>
        </div>

        <div class="doc-cufe-section" style="display:flex; gap:16px; align-items:flex-start;">
            <div style="flex:1;">
                <div class="doc-cufe-line"></div>
                <p class="cufe-label">CUFE (Codigo Unico de Validacion Electronica)</p>
                <p class="cufe-hash" style="font-size:9px; word-break:break-all;">${cufe}</p>
                <p class="cufe-date">Fecha de generacion: ${escapeHtml(document.getElementById('issueDate').value)} T${new Date().toLocaleTimeString('es-PA')}</p>
            </div>
            <div id="previewQrCode" style="width:100px;height:100px;background:#f0f0f0;display:flex;align-items:center;justify-content:center;border:1px solid #ddd;">
                <span style="color:#999;font-size:10px;">QR</span>
            </div>
        </div>

        <div class="doc-footer-bar">
            <p>${escapeHtml(state.settings.company_name || 'FacturaPro')} - Sistema de Facturacion Electronica</p>
            <p>Documento generado automaticamente por el sistema. Este documento no requiere firma.</p>
        </div>
    `;

    // Fetch QR code from server
    const qrData = `${state.settings.company_ruc || ''}|${invoiceNumber}|${document.getElementById('issueDate').value}|${result.total.toFixed(2)}`;
    fetch(API + '/invoices/qr-data', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': state.csrfToken },
        body: JSON.stringify({ data: qrData })
    })
    .then(r => r.ok ? r.text() : null)
    .then(svg => {
        if (svg) {
            const qrDiv = document.getElementById('previewQrCode');
            if (qrDiv) qrDiv.innerHTML = svg;
        }
    })
    .catch(() => {});
}

function openModal(id) {
    document.getElementById(id).classList.add('open');
}

function toast(message, type = 'success') {
    const element = document.getElementById('toast');
    const iconMap = {
        success: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22,4 12,14.01 9,11.01"/></svg>',
        error: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>',
        warning: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
    };
    element.className = 'toast toast-' + type;
    element.innerHTML = `<span class="toast-icon">${iconMap[type] || iconMap.success}</span> ${message}`;
    element.classList.add('show');
    clearTimeout(element._timeout);
    element._timeout = setTimeout(() => element.classList.remove('show'), 3500);
}

function rebindViewButtons() {
    document.querySelectorAll('.view-panel [data-view]').forEach(button => {
        button.addEventListener('click', event => {
            event.preventDefault();
            showView(event.currentTarget.dataset.view);
        });
    });
}

function bindEntityActions(entity) {
    document.querySelectorAll(`[data-edit-${entity}]`).forEach(button => {
        button.addEventListener('click', () => startEdit(entity, Number(button.dataset[`edit${capitalize(entity)}`])));
    });

    document.querySelectorAll(`[data-delete-${entity}]`).forEach(button => {
        button.addEventListener('click', () => deleteEntity(entity, Number(button.dataset[`delete${capitalize(entity)}`])));
    });
}

function startEdit(entity, id) {
    if (entity === 'client') {
        state.editingClientId = id;
        renderClientsView();
    }

    if (entity === 'product') {
        state.editingProductId = id;
        renderProductsView();
    }

    if (entity === 'user') {
        state.editingUserId = id;
        renderUsersView();
    }
}

async function deleteEntity(entity, id) {
    if (!confirm('Esta accion eliminara el registro seleccionado. Desea continuar?')) {
        return;
    }

    const routeMap = {
        client: '/clients',
        product: '/products',
        user: '/users',
    };

    try {
        const response = await apiDelete(`${routeMap[entity]}&id=${id}`);
        await refreshEntity(entity);
        toast(response.message);
    } catch (error) {
        toast(error.message, 'error');
    }
}

async function refreshEntity(entity) {
    if (entity === 'client') {
        state.editingClientId = null;
        state.clients = (await apiGet('/clients')).data || [];
        renderClients();
        renderClientsView();
    }

    if (entity === 'product') {
        state.editingProductId = null;
        state.products = (await apiGet('/products')).data || [];
        renderProductOptions();
        renderProductsView();
    }

    if (entity === 'user') {
        state.editingUserId = null;
        state.users = (await apiGet('/users')).data || [];
        renderUsersView();
    }
}

function exportReportExcel() {
    const rows = [
        ['No. Factura', 'Cliente', 'Fecha', 'Estado', 'Subtotal', 'ITBMS', 'Total'],
        ...state.invoices.map(invoice => [
            invoice.invoice_number,
            invoice.client_name,
            invoice.issue_date,
            invoice.status_label || invoice.status,
            Number(invoice.subtotal).toFixed(2),
            Number(invoice.tax).toFixed(2),
            Number(invoice.total).toFixed(2),
        ]),
    ];
    const html = `<table>${rows.map(row => `<tr>${row.map(cell => `<td>${escapeHtml(cell)}</td>`).join('')}</tr>`).join('')}</table>`;
    downloadBlob(html, 'reporte-facturas.xls', 'application/vnd.ms-excel;charset=utf-8');
    toast('Reporte exportado para Excel.');
}

function exportReportPdf() {
    const reportHtml = `
        <html>
        <head>
            <title>Reporte de Ventas</title>
            <style>
                body { font-family: Arial, sans-serif; color: #191c1e; padding: 32px; }
                h1 { color: #00236f; margin-bottom: 4px; }
                table { border-collapse: collapse; width: 100%; margin-top: 24px; }
                th, td { border: 1px solid #c5c5d3; padding: 8px; text-align: left; font-size: 12px; }
                th { background: #f3f4f6; text-transform: uppercase; }
                .totals { margin-top: 16px; font-weight: 700; }
            </style>
        </head>
        <body>
            <h1>Reporte de Ventas</h1>
            <p>FacturaPro - Exportacion PDF</p>
            ${invoiceTable(state.invoices)}
            <p class="totals">Total vendido: ${money.format(state.invoices.reduce((sum, invoice) => sum + Number(invoice.total), 0))}</p>
        </body>
        </html>
    `;
    const printWindow = window.open('', '_blank', 'width=1000,height=700');
    printWindow.document.write(reportHtml);
    printWindow.document.close();
    printWindow.focus();
    printWindow.print();
}

function downloadBlob(content, filename, type) {
    const blob = new Blob([content], { type });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.append(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

function capitalize(value) {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    }[char]));
}

function cryptoRandom() {
    const values = new Uint32Array(4);
    window.crypto.getRandomValues(values);
    return Array.from(values, value => value.toString(16).padStart(8, '0')).join('-').toUpperCase();
}
