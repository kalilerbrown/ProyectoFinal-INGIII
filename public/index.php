<?php
$config = require __DIR__ . '/../config/config.php';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Sistema de facturacion electronica para Panama. Genera facturas con ITBMS, CUFE y cumplimiento fiscal.">
    <meta name="keywords" content="facturacion electronica, Panama, ITBMS, CUFE, facturas, sistema contable">
    <meta name="author" content="FacturaPro">
    <meta name="robots" content="index, follow">
    <meta property="og:title" content="<?= htmlspecialchars($config['app_name']) ?> - Facturacion Electronica">
    <meta property="og:description" content="Sistema de facturacion electronica para Panama. Genera facturas con ITBMS, CUFE y cumplimiento fiscal.">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_PA">
    <title><?= htmlspecialchars($config['app_name']) ?> | Facturacion Electronica</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
    <a href="#main-content" class="skip-link">Saltar al contenido principal</a>
    <section class="login-screen" id="loginScreen">
        <div class="login-decoration">
            <div class="login-deco-circle login-deco-1"></div>
            <div class="login-deco-circle login-deco-2"></div>
            <div class="login-deco-circle login-deco-3"></div>
        </div>
        <div class="login-panel">
            <div class="login-brand">
                <div class="login-logo">
                    <svg width="56" height="56" viewBox="0 0 56 56" fill="none">
                        <rect width="56" height="56" rx="14" fill="#00236F"/>
                        <path d="M16 16h10c5 0 9 4 9 9v0c0 5-4 9-9 9h-5v7h-5V16zm5 12h5c2.8 0 5-2.2 5-5s-2.2-5-5-5h-5v10z" fill="#fff"/>
                        <circle cx="40" cy="40" r="8" fill="#16a34a"/>
                        <path d="M37 40l2 2 4-4" stroke="#fff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <h1>Facturacion Electronica</h1>
                <p>Acceso seguro al sistema de facturacion</p>
            </div>
            <form id="loginForm" class="login-form">
                <div id="loginError" class="login-error" style="display:none;"></div>
                <label class="field">
                    <span>Correo electronico</span>
                    <div class="input-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6b7280" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 4L12 13L2 4"/></svg>
                        <input type="email" id="loginEmail" placeholder="correo@ejemplo.com" required>
                    </div>
                </label>
                <label class="field">
                    <span>Contrasena</span>
                    <div class="input-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6b7280" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
                        <input type="password" id="loginPassword" placeholder="Ingrese su contrasena" required>
                        <button type="button" class="toggle-password" id="togglePasswordBtn" onclick="togglePassword()" aria-label="Mostrar contrasena">
                            <svg id="eyeOpen" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6b7280" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg id="eyeClosed" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6b7280" stroke-width="2" style="display:none;" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </label>
                <div class="login-options">
                    <label class="check-row"><input type="checkbox"> Recordarme</label>
                    <a href="#" class="forgot-link">Olvidaste tu contrasena?</a>
                </div>
                <button class="primary-button full-width" type="submit" id="loginBtn">Iniciar Sesion</button>
            </form>
            <div class="login-footer">
                <p>Demo local conectada a MySQL de XAMPP</p>
                <a href="#">Soporte tecnico</a>
            </div>
        </div>
    </section>

    <aside class="sidebar">
        <div class="sidebar-brand">
            <div class="brand-icon-sidebar">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none">
                    <path d="M4 4h4c3.3 0 6 2.7 6 6v0c0 3.3-2.7 6-6 6H6v4H2V4zm4 8h4c1.1 0 2-.9 2-2s-.9-2-2-2H6v4z" fill="#fff"/>
                </svg>
            </div>
            <div>
                <strong>FacturaPro</strong>
                <span>SISTEMA CONTABLE</span>
            </div>
        </div>

        <nav class="nav">
            <a class="active" href="#" data-view="dashboard">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                Dashboard
            </a>
            <a href="#" data-view="history">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12,6 12,12 16,14"/></svg>
                Historial
            </a>
            <a href="#" data-view="clients">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>
                Clientes
            </a>
            <a href="#" data-view="products">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg>
                Productos
            </a>
            <a href="#" data-view="invoice">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14,2 14,8 20,8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10,9 9,9 8,9"/></svg>
                Facturacion
            </a>
            <a href="#" data-view="reports">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                Reportes
            </a>
            <div class="nav-divider"></div>
            <a href="#" data-view="users">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                Usuarios
            </a>
            <a href="#" data-view="settings">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-2 2 2 2 0 01-2-2v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 01-2-2 2 2 0 012-2h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 010-2.83 2 2 0 012.83 0l.06.06a1.65 1.65 0 001.82.33H9a1.65 1.65 0 001-1.51V3a2 2 0 012-2 2 2 0 012 2v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 0 2 2 0 010 2.83l-.06.06a1.65 1.65 0 00-.33 1.82V9a1.65 1.65 0 001.51 1H21a2 2 0 012 2 2 2 0 01-2 2h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
                Ajustes
            </a>
        </nav>
    </aside>

    <main class="main-shell" id="main-content">
        <header class="topbar">
            <div class="topbar-left">
                <button class="icon-button mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Abrir menu de navegacion">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
                </button>
                <h1>Facturacion Electronica</h1>
            </div>
            <div class="top-actions">
                <div class="divider"></div>
                <button class="profile-button" type="button" data-view="profile">
                    <span class="avatar" id="topbarAvatar">U</span>
                    <div class="profile-info">
                        <strong id="topbarName">Usuario</strong>
                        <span id="topbarRole">Cargando...</span>
                    </div>
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6,9 12,15 18,9"/></svg>
                </button>
            </div>
        </header>

        <section class="canvas">
            <section class="view-panel" id="view-dashboard"></section>
            <section class="view-panel hidden" id="view-history"></section>
            <section class="view-panel hidden" id="view-clients"></section>
            <section class="view-panel hidden" id="view-products"></section>
            <section class="view-panel hidden" id="view-reports"></section>
            <section class="view-panel hidden" id="view-users"></section>
            <section class="view-panel hidden" id="view-settings"></section>
            <section class="view-panel hidden" id="view-profile"></section>

            <section class="view-panel hidden" id="view-invoice">
                <div class="page-head">
                    <div>
                        <h2>Crear Factura Electronica</h2>
                        <p>Complete los detalles a continuacion para generar un nuevo documento fiscal.</p>
                    </div>
                </div>

                <section class="surface">
                    <form id="invoiceForm" class="invoice-form">
                        <div class="form-grid document-section">
                            <label class="field span-6">
                                <span>Cliente <b>*</b></span>
                                <select id="clientSelect" required>
                                    <option value="">Seleccione un cliente registrado...</option>
                                </select>
                                <button class="link-button" type="button" data-view="clients" data-return="invoice">+ Nuevo Cliente</button>
                            </label>

                            <label class="field span-3">
                                <span>Fecha de Emision</span>
                                <input id="issueDate" type="date" required>
                            </label>

                            <label class="field span-3">
                                <span>Tipo de Emision <b>*</b></span>
                                <select id="tipoEmision" required>
                                    <option value="01">01 - Emision Normal</option>
                                    <option value="02">02 - Contingencia</option>
                                    <option value="03">03 - Nota de Credito</option>
                                    <option value="04">04 - Nota de Debito</option>
                                </select>
                            </label>

                            <label class="field span-3">
                                <span>Punto de Facturacion</span>
                                <input id="billingPoint" type="text" value="001" maxlength="3" pattern="[0-9]{3}">
                            </label>

                            <label class="field span-3">
                                <span>Metodo de Pago <b>*</b></span>
                                <select id="metodoPago" required>
                                    <option value="efectivo">Efectivo</option>
                                    <option value="cheque">Cheque</option>
                                    <option value="transferencia">Transferencia</option>
                                    <option value="tarjeta">Tarjeta</option>
                                </select>
                            </label>

                            <label class="field span-3">
                                <span>Descuento Global (%)</span>
                                <input id="descuentoGlobal" type="number" min="0" max="100" step="0.01" value="0">
                            </label>
                        </div>

                        <section class="line-items">
                            <h3>Detalle de Productos o Servicios</h3>
                            <div class="search-row">
                                <label class="search-box">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6b7280" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                    <input id="productSearch" type="search" placeholder="Buscar producto por codigo o nombre...">
                                </label>
                                <select id="productSelect"></select>
                                <button class="secondary-button" id="addItemBtn" type="button">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    Agregar a Factura
                                </button>
                            </div>

                            <div class="table-wrap">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Producto / Servicio</th>
                                            <th>Cantidad</th>
                                            <th>Precio Unitario</th>
                                            <th>Dto. %</th>
                                            <th>ITBMS</th>
                                            <th>Subtotal</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="itemsBody"></tbody>
                                </table>
                            </div>
                        </section>

                        <section class="summary-grid">
                            <div class="form-grid document-section">
                                <label class="field span-3">
                                    <span>Condicion de Pago <b>*</b></span>
                                    <select id="condicionPago" required>
                                        <option value="01">01 - Contado</option>
                                        <option value="02">02 - Credito</option>
                                    </select>
                                </label>

                                <label class="field span-6 notes">
                                    <span>Observaciones</span>
                                    <textarea id="notes" placeholder="Ej. Pago a 30 dias, incluye soporte basico..."></textarea>
                                </label>
                            </div>

                            <div class="totals">
                                <div><span>Subtotal</span><strong id="subtotal">$0.00</strong></div>
                                <div><span>Descuento</span><strong id="discount">$0.00</strong></div>
                                <div><span>ITBMS (7%)</span><strong id="tax">$0.00</strong></div>
                                <div class="grand-total"><span>Total</span><strong id="total">$0.00</strong></div>
                            </div>
                        </section>

                        <footer class="actions">
                            <button class="ghost-button" type="reset">Cancelar</button>
                            <button class="secondary-button" id="previewBtn" type="button">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                Vista Previa
                            </button>
                            <button class="primary-button" type="submit">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17,21 17,13 7,13 7,21"/><polyline points="7,3 7,8 15,8"/></svg>
                                Guardar Factura
                            </button>
                        </footer>
                    </form>
                </section>
            </section>
        </section>
    </main>

    <div class="modal" id="previewModal" aria-hidden="true">
        <div class="modal-card preview-card">
            <div class="modal-banner">
                <span>Documento generado desde datos reales del formulario</span>
                <button type="button" data-close aria-label="Cerrar modal">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="modal-body">
                <div class="message-bar">Revise la informacion antes de guardar o emitir.</div>
                <article class="document-preview" id="documentPreview"></article>
                <div class="modal-actions">
                    <button class="secondary-button" type="button" onclick="window.print()">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6,9 6,2 18,2 18,9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                        Imprimir
                    </button>
                    <button class="ghost-button" type="button" data-close>Cerrar</button>
                    <button class="primary-button" type="button" id="saveFromPreview">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17,21 17,13 7,13 7,21"/><polyline points="7,3 7,8 15,8"/></svg>
                        Guardar Factura
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal" id="viewInvoiceModal" aria-hidden="true">
        <div class="modal-card preview-card">
            <div class="modal-banner">
                <span>Factura emitida</span>
                <button type="button" data-close aria-label="Cerrar modal">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="modal-body">
                <article class="document-preview" id="viewInvoiceDocument"></article>
                <div class="modal-actions">
                    <button class="ghost-button" type="button" data-close>Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="toast" id="toast"></div>
    <script src="assets/js/app.js?v=<?= filemtime(__DIR__ . '/assets/js/app.js') ?>"></script>
</body>
</html>
