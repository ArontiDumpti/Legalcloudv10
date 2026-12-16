<!DOCTYPE html>
<html lang="es" class="is-landing" data-api-base="{{ url('/api/v1') }}" data-api-mode="{{ config('legalcloud.api_mode', 'api') }}" data-initial-view="{{ $initialView ?? 'dashboard' }}" data-initial-settings-section="{{ $settingsSection ?? 'profile' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f4f5ef">
    <title>LegalCloud AI | Gestión documental</title>
    <script>
        (function () {
            try {
                var theme = localStorage.getItem('legalcloud.appearance') || 'system';
                var palette = localStorage.getItem('legalcloud.palette') || 'bosque';
                document.documentElement.dataset.theme = theme;
                document.documentElement.dataset.palette = palette;
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600|instrument-serif:400" rel="stylesheet">
    <link rel="stylesheet" href="{{ mix('css/app.css') }}">
    <script src="{{ mix('js/app.js') }}" defer></script>
</head>
<body>
<div class="landing-gate" data-landing>
    <header class="landing-nav">
        <div class="landing-nav-bar">
            <a class="brand landing-brand" href="#inicio" aria-label="LegalCloud AI, inicio"><span class="brand-mark">lc<span>.</span></span><span class="brand-name">legalcloud<span>AI</span></span></a>
            <nav class="landing-menu" aria-label="Portada">
                <a href="#inicio">Inicio</a>
                <a href="#caracteristicas">Características</a>
                <a href="#beneficios">Beneficios</a>
                <a href="#planes">Planes</a>
            </nav>
            <div class="landing-nav-actions">
                <button class="landing-login" type="button" data-open-login>Iniciar sesión</button>
                <button class="landing-signup" type="button" data-open-register>Crear cuenta</button>
            </div>
        </div>
    </header>
    <section class="landing-hero" id="inicio" aria-labelledby="landing-title">
        <div class="landing-hero-copy">
            <p class="landing-kicker">Gestión documental</p>
            <h1 id="landing-title">El expediente, el archivo y la consulta en un solo espacio.</h1>
            <p class="landing-hero-lead">Cada caso guarda sus documentos, su estado y su responsable. La búsqueda localiza el archivo y el asistente responde citando la página de la que sale la respuesta.</p>
            <div class="landing-cta">
                <button class="landing-btn landing-btn-solid" type="button" data-open-register>Crear cuenta</button>
                <button class="landing-btn landing-btn-ghost" type="button" data-open-login>Iniciar sesión</button>
            </div>
        </div>
        <figure class="landing-hero-visual">
            <div class="hero-app">
                <aside class="hero-side">
                    <p>Expedientes</p>
                    <div class="hero-case is-on"><strong>181-2026</strong><small>Civil · Arrendamiento</small></div>
                    <div class="hero-case"><strong>044-2026</strong><small>Laboral</small></div>
                    <div class="hero-case"><strong>312-2025</strong><small>Familiar</small></div>
                </aside>
                <div class="hero-main">
                    <header><span>contrato-arrendamiento.pdf</span><em>Indexado</em></header>
                    <h2>Cláusula 4</h2>
                    <p class="hero-excerpt">El plazo para contestar es de quince días hábiles contados desde la notificación.</p>
                    <p class="hero-cite">Fuente · pág. 2</p>
                </div>
            </div>
        </figure>
    </section>
    <section class="landing-block" id="caracteristicas" aria-labelledby="caracteristicas-title">
        <div class="landing-block-head">
            <p class="landing-kicker is-badge"><i data-icon="grid"></i>Características</p>
            <h2 id="caracteristicas-title">Lo que cubre el espacio de trabajo</h2>
            <p>Del archivo del expediente a la consulta, sin salir de la organización.</p>
        </div>
        <div class="feature-grid">
            <article class="feature-card">
                <span class="landing-feature-icon"><i data-icon="folder"></i></span>
                <div>
                    <h3>Gestión documental</h3>
                    <p>Expedientes y archivos quedan en el mismo lugar, con su estado y su responsable.</p>
                </div>
            </article>
            <article class="feature-card">
                <span class="landing-feature-icon"><i data-icon="search"></i></span>
                <div>
                    <h3>Búsqueda inteligente</h3>
                    <p>Localiza un documento o un fragmento sin recorrer carpeta por carpeta.</p>
                </div>
            </article>
            <article class="feature-card">
                <span class="landing-feature-icon"><i data-icon="shield"></i></span>
                <div>
                    <h3>Seguridad</h3>
                    <p>Cada persona entra a lo que le corresponde, con registro de lo que hace.</p>
                </div>
            </article>
            <article class="feature-card">
                <span class="landing-feature-icon"><i data-icon="bell"></i></span>
                <div>
                    <h3>Notificaciones</h3>
                    <p>Avisos cuando un archivo se procesa, cambia o queda listo para consultar.</p>
                </div>
            </article>
        </div>
    </section>
    <section class="landing-block landing-block-band" id="beneficios" aria-labelledby="beneficios-title">
        <div class="landing-block-head">
            <p class="landing-kicker is-badge"><i data-icon="sparkles"></i>Beneficios</p>
            <h2 id="beneficios-title">Menos búsqueda suelta, más control</h2>
            <p>El equipo trabaja sobre los mismos expedientes, con una sola fuente.</p>
        </div>
        <ol class="benefit-grid">
            <li>
                <span>01</span>
                <h3>El expediente reunido</h3>
                <p>Documentos, versiones y estado viven juntos. No hay que armar el caso desde el correo.</p>
            </li>
            <li>
                <span>02</span>
                <h3>Consulta con contexto</h3>
                <p>La búsqueda y el asistente se apoyan en lo que ya está cargado en la organización.</p>
            </li>
            <li>
                <span>03</span>
                <h3>Orden para el equipo</h3>
                <p>Roles, auditoría y un espacio compartido, sin mezclar el trabajo de cada persona.</p>
            </li>
        </ol>
    </section>
    <section class="landing-block" id="planes" aria-labelledby="planes-title">
        <div class="landing-block-head">
            <p class="landing-kicker is-badge"><i data-icon="tag"></i>Planes</p>
            <h2 id="planes-title">Elige el plan de tu espacio</h2>
            <p>Empieza en Free y escala a Pro o Enterprise cuando tu institución lo necesite.</p>
        </div>
        <div class="landing-plan-grid">
            <article class="plan-card">
                <span class="plan-badge">Free</span>
                <p class="plan-price"><em>$0</em> <span>/ mes</span></p>
                <ul class="plan-list">
                    <li><i data-icon="check"></i>Resumen y expedientes</li>
                    <li><i data-icon="check"></i>Biblioteca de documentos</li>
                    <li><i data-icon="check"></i>Un espacio de trabajo</li>
                    <li><i data-icon="check"></i>Hasta 3 cuentas</li>
                    <li><i data-icon="check"></i>Hasta 1 GB de almacenamiento</li>
                    <li><i data-icon="check"></i>Soporte por correo</li>
                </ul>
                <button class="landing-btn landing-btn-ghost" type="button" data-open-register>Crear cuenta</button>
            </article>
            <article class="plan-card is-pro">
                <span class="plan-badge">Pro</span>
                <p class="plan-price"><em>$50</em> <span>/ mes</span></p>
                <ul class="plan-list">
                    <li><i data-icon="check"></i>Todo lo de Free</li>
                    <li><i data-icon="check"></i>OCR y procesamiento</li>
                    <li><i data-icon="check"></i>Búsqueda y asistente IA</li>
                    <li><i data-icon="check"></i>Usuarios, roles y auditoría</li>
                    <li><i data-icon="check"></i>Hasta 10 cuentas de empleados</li>
                    <li><i data-icon="check"></i>Almacenamiento hasta 100 GB</li>
                </ul>
                <button class="landing-btn landing-btn-solid" type="button" data-open-login>Iniciar sesión</button>
            </article>
            <article class="plan-card is-enterprise">
                <span class="plan-badge">Enterprise</span>
                <p class="plan-price"><em>$350</em> <span>/ mes</span></p>
                <ul class="plan-list">
                    <li><i data-icon="check"></i>Todo lo de Pro</li>
                    <li><i data-icon="check"></i>Cuentas de empleados ilimitadas</li>
                    <li><i data-icon="check"></i>Almacenamiento ilimitado</li>
                    <li><i data-icon="check"></i>Personalización según la región</li>
                    <li><i data-icon="check"></i>Varios espacios y escala institucional</li>
                    <li><i data-icon="check"></i>Prioridad en soporte y onboarding</li>
                </ul>
                <button class="landing-btn landing-btn-ghost" type="button" data-open-login>Iniciar sesión</button>
            </article>
        </div>
    </section>
    <section class="landing-story" id="recorrido" data-landing-story aria-labelledby="recorrido-title">
        <div class="landing-story-pin">
            <div class="landing-story-copy">
                <p class="landing-kicker is-badge"><i data-icon="file"></i>Ejemplo</p>
                <h2 id="recorrido-title" data-story-title>Abres el PDF del expediente</h2>
                <p data-story-text>El archivo se ve en el visor, con la página y el fragmento que vas a consultar.</p>
                <ol class="landing-story-steps">
                    <li class="is-active" data-story-step="0"><strong>1</strong><span>Vista del PDF</span></li>
                    <li data-story-step="1"><strong>2</strong><span>Pregunta al asistente</span></li>
                    <li data-story-step="2"><strong>3</strong><span>Respuesta con cita</span></li>
                </ol>
            </div>
            <div class="landing-story-stage" aria-live="polite">
                <article class="story-frame is-active" data-story-frame="0">
                    <header class="story-appbar"><span class="story-dot"></span><span>contrato-arrendamiento.pdf</span><em>Pág. 2</em></header>
                    <div class="story-sheet">
                        <p class="story-kicker">Cláusula 4 · Plazos</p>
                        <h3>Contrato de arrendamiento</h3>
                        <p>El arrendatario deberá comunicar cualquier observación por escrito.</p>
                        <p class="story-highlight">El plazo para contestar es de quince días hábiles contados desde la notificación.</p>
                        <p>Vencido ese término, se tendrá por aceptado lo comunicado.</p>
                    </div>
                </article>
                <article class="story-frame" data-story-frame="1">
                    <header class="story-appbar"><span class="story-dot"></span><span>Asistente · contrato-arrendamiento.pdf</span></header>
                    <div class="story-split">
                        <div class="story-sheet is-compact">
                            <p class="story-highlight">…quince días hábiles contados desde la notificación.</p>
                            <small>Página 2 · cláusula 4</small>
                        </div>
                        <div class="story-chat">
                            <p class="story-bubble is-user">¿Cuál es el plazo para contestar?</p>
                            <p class="story-bubble is-pending">Buscando en el PDF…</p>
                        </div>
                    </div>
                </article>
                <article class="story-frame" data-story-frame="2">
                    <header class="story-appbar"><span class="story-dot"></span><span>Asistente · contrato-arrendamiento.pdf</span></header>
                    <div class="story-split">
                        <div class="story-sheet is-compact">
                            <p class="story-highlight">El plazo para contestar es de quince días hábiles.</p>
                            <small>Página 2 · cláusula 4</small>
                        </div>
                        <div class="story-chat">
                            <p class="story-bubble is-user">¿Cuál es el plazo para contestar?</p>
                            <p class="story-bubble is-ai">Son quince días hábiles desde la notificación, según la cláusula 4.</p>
                            <p class="story-cite"><i data-icon="file"></i> contrato-arrendamiento.pdf · pág. 2</p>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </section>
    <section class="landing-join" aria-labelledby="join-title">
        <h2 id="join-title">Únete a los equipos que están ordenando su trabajo con LegalCloud</h2>
        <form class="landing-join-form" data-join-form>
            <input name="email" type="email" inputmode="email" autocomplete="email" placeholder="Correo electrónico" aria-label="Correo electrónico" required>
            <button type="submit">Iniciar prueba gratis</button>
        </form>
    </section>
    <footer class="landing-footer" id="contacto">
        <div class="landing-footer-bar">
            <a class="brand landing-brand" href="#inicio" aria-label="LegalCloud AI, inicio"><span class="brand-mark">lc<span>.</span></span><span class="brand-name">legalcloud<span>AI</span></span></a>
            <p>Expedientes, archivos y consultas para equipos legales.</p>
            <small>© 2026 LegalCloud AI.</small>
        </div>
    </footer>
</div>
<div class="auth-gate" data-auth-gate hidden>
    <form class="auth-card" data-login-form>
        <span class="brand-mark">lc<span>.</span></span>
        <p class="eyebrow">ACCESO</p>
        <h1>Entra a tu espacio</h1>
        <p>Usa la cuenta de tu organización para consultar expedientes y documentos.</p>
        <label>Correo<input name="email" type="email" autocomplete="username" required></label>
        <label>Contraseña<input name="password" type="password" autocomplete="current-password" required minlength="12"></label>
        <p class="auth-error" data-login-error hidden></p>
        <button class="button button-primary" type="submit">Iniciar sesión</button>
        <button class="button button-quiet" type="button" data-open-register>Crear una cuenta gratis</button>
        <button class="button button-quiet" type="button" data-back-landing>Volver a la portada</button>
    </form>
    <form class="auth-card" data-register-form hidden>
        <span class="brand-mark">lc<span>.</span></span>
        <p class="eyebrow">CUENTA FREE</p>
        <h1>Crea tu espacio</h1>
        <p>Disfruta de la versión base. Los beneficios andan en Pro.</p>
        <label>Nombre del espacio<input name="organization" type="text" autocomplete="organization" required minlength="2" maxlength="180"></label>
        <label>Tu nombre<input name="name" type="text" autocomplete="name" required minlength="2" maxlength="160"></label>
        <label>Correo<input name="email" type="email" autocomplete="email" required></label>
        <label>Contraseña<input name="password" type="password" autocomplete="new-password" required minlength="12"></label>
        <label>Confirmar contraseña<input name="password_confirmation" type="password" autocomplete="new-password" required minlength="12"></label>
        <p class="auth-error" data-register-error hidden></p>
        <button class="button button-primary" type="submit">Crear cuenta Free</button>
        <button class="button button-quiet" type="button" data-open-login>Ya tengo cuenta</button>
        <button class="button button-quiet" type="button" data-back-landing>Volver a la portada</button>
    </form>
</div>
<div class="app-shell" hidden>
    <div class="mobile-scrim" data-scrim></div>
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="/" aria-label="LegalCloud AI, inicio"><span class="brand-mark">lc<span>.</span></span><span class="brand-name">legalcloud<span>AI</span></span></a>
        <div class="tenant-block" aria-label="Institución y sesión">
            <div class="workspace-switcher" title="Institución contratante y su espacio de trabajo">
                <span class="workspace-mark" data-workspace-mark aria-hidden="true"><i data-icon="building" data-workspace-icon></i></span>
                <span class="workspace-copy">
                    <strong data-workspace-name>Tu institución</strong>
                    <small data-workspace-meta>Espacio de trabajo</small>
                </span>
                <span class="workspace-plan" data-workspace-plan>Free</span>
            </div>
            <div class="tenant-divider" aria-hidden="true"></div>
            <button class="profile-button" type="button" data-nav="settings" title="Usuario en sesión y rol en la institución">
                <span class="profile-avatar" data-profile-avatar aria-hidden="true">LC</span>
                <span class="profile-copy">
                    <strong data-profile-name>Usuario</strong>
                    <small data-profile-role>Rol en la institución</small>
                </span>
                <span class="profile-caret" aria-hidden="true"><i data-icon="chevron-down"></i></span>
            </button>
        </div>
        <nav class="side-nav" aria-label="Navegación principal">
            <p class="nav-label">ESPACIO DE TRABAJO</p>
            <button class="nav-link is-active" data-nav="dashboard"><i data-icon="grid"></i><span>Resumen</span></button>
            <button class="nav-link" data-nav="cases"><i data-icon="folder"></i><span>Expedientes</span><span class="nav-count" data-case-count>0</span></button>
            <button class="nav-link" data-nav="documents"><i data-icon="file"></i><span>Documentos</span></button>
            <button class="nav-link" data-nav="ocr"><i data-icon="scan"></i><span>Procesamiento</span></button>
            <button class="nav-link" data-nav="search"><i data-icon="search"></i><span>Búsqueda inteligente</span></button>
            <button class="nav-link" data-nav="assistant"><i data-icon="sparkles"></i><span>Asistente IA</span><span class="nav-new">IA</span></button>
            <button class="nav-link" data-nav="notifications"><i data-icon="bell"></i><span>Notificaciones</span></button>
            <p class="nav-label nav-label-spaced">ADMINISTRACIÓN</p>
            <button class="nav-link" data-nav="users"><i data-icon="users"></i><span>Usuarios y roles</span></button>
            <button class="nav-link" data-nav="categories"><i data-icon="folder"></i><span>Categorías</span></button>
            <button class="nav-link" data-nav="audit"><i data-icon="activity"></i><span>Auditoría</span></button>
        </nav>
        <div class="sidebar-bottom">
            <div class="secure-note"><span class="secure-icon"><i data-icon="shield"></i></span><span><strong>Espacio protegido</strong><small>Trazabilidad activa</small></span><span class="secure-dot"></span></div>
            <button class="nav-link logout-link" type="button" data-logout><i data-icon="close"></i><span>Cerrar sesión</span></button>
        </div>
    </aside>
    <main class="main-area">
        <header class="topbar">
            <button class="icon-button menu-toggle" type="button" aria-label="Abrir menú" data-menu-toggle><i data-icon="menu"></i></button>
            <div class="breadcrumbs"><span class="breadcrumb-kind">Institución</span><span data-org-label>Tu institución</span><i data-icon="chevron-right"></i><strong data-breadcrumb>Resumen</strong></div>
            <div class="topbar-actions">
                <button class="icon-button notification-button" type="button" aria-label="Notificaciones" title="Notificaciones" data-notifications><i data-icon="bell"></i><span class="notification-dot"></span></button>
                <span class="topbar-divider"></span><span class="today-label" data-today>Hoy</span>
            </div>
            <div class="notification-popover" data-notification-popover hidden>
                <div class="popover-heading"><strong>Notificaciones</strong><span data-notification-count>0</span><button class="button button-quiet" type="button" data-notifications-read-all>Marcar todas</button><button class="button button-quiet" type="button" data-nav="notifications">Ver todas</button></div>
                <div data-notification-list><div class="empty-state">No hay notificaciones.</div></div>
            </div>
        </header>
        <section class="page-content" id="page-content" aria-live="polite"></section>
    </main>
</div>
<dialog class="modal" id="case-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">NUEVO REGISTRO</div><h2>Crear expediente</h2><p class="modal-description">Añade un expediente al espacio documental de tu organización.</p>
    <form class="form-stack" data-case-form>
        <label>Referencia<input name="reference" placeholder="EXP-2026-025" required maxlength="80"></label>
        <label>Nombre del expediente<input name="title" placeholder="Ej. Revisión normativa de contratación" required maxlength="200"></label>
        <label>Categoría<select name="matter" required><option value="" selected disabled>Elige una categoría</option><option value="laborales">Laborales</option><option value="familiar">Familiar</option><option value="administrativos">Administrativos y regulatorios</option><option value="corporativos">Corporativos y comerciales</option><option value="civil">Civil</option><option value="penal">Penal</option></select></label>
        <label>Descripción<textarea name="description" rows="3" placeholder="Contexto o notas iniciales"></textarea></label>
        <div class="form-actions"><button class="button button-quiet" type="button" data-dismiss>Cancelar</button><button class="button button-primary" type="submit">Crear expediente <i data-icon="arrow-right"></i></button></div>
    </form>
</dialog>
<dialog class="modal" id="delete-case-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">DOBLE CONFIRMACIÓN</div>
    <h2>Borrar expediente</h2>
    <p class="modal-description">Vas a borrar <strong data-delete-case-name></strong>. Sus documentos dejarán de verse. Para continuar, escribe esta frase tal cual:</p>
    <p class="confirm-phrase">Quiero borrar este expediente</p>
    <form class="form-stack" data-delete-case-form>
        <label>Confirmación<input name="confirm" type="text" autocomplete="off" spellcheck="false" placeholder="Escribe la frase" data-delete-case-phrase></label>
        <div class="form-actions"><button class="button button-quiet" type="button" data-dismiss>Cancelar</button><button class="button button-danger" type="submit" data-delete-case-submit disabled>Borrar expediente</button></div>
    </form>
</dialog>
<dialog class="modal" id="upload-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">BIBLIOTECA DOCUMENTAL</div><h2>Cargar documento</h2><p class="modal-description">El PDF quedará vinculado a un expediente. El texto se extrae al cargarlo y queda listo para consultar.</p>
    <form class="form-stack" data-upload-form>
        <label class="drop-zone"><i data-icon="upload"></i><strong>Selecciona un PDF</strong><small>PDF con texto · máximo 25 MB. El sistema extrae el texto y lo deja listo para consultar.</small><input type="file" name="file" accept=".pdf,application/pdf" required></label>
        <label>Expediente<select name="caseId" required data-case-select></select></label>
        <label>Categoría<select name="categoryId" data-category-select><option value="">Sin categoría</option></select></label>
        <label>Título<input name="title" placeholder="Nombre del documento" required maxlength="200"></label>
        <div class="form-actions"><button class="button button-quiet" type="button" data-dismiss>Cancelar</button><button class="button button-primary" type="submit">Cargar documento <i data-icon="arrow-up"></i></button></div>
    </form>
</dialog>
<dialog class="modal" id="document-edit-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">BIBLIOTECA DOCUMENTAL</div><h2>Editar documento</h2><p class="modal-description" data-document-label></p>
    <form class="form-stack" data-document-edit-form>
        <input type="hidden" name="documentId">
        <label>Título<input name="title" required maxlength="200"></label>
        <label>Descripción<textarea name="description" rows="3" maxlength="2000" placeholder="Notas o contexto del documento"></textarea></label>
        <div class="form-actions"><button class="button button-quiet" type="button" data-dismiss>Cancelar</button><button class="button button-primary" type="submit">Guardar cambios</button></div>
    </form>
</dialog>
<dialog class="modal" id="document-version-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">BIBLIOTECA DOCUMENTAL</div><h2>Nueva versión</h2><p class="modal-description">El archivo sustituye la versión actual de <strong data-document-label></strong> y vuelve a extraerse.</p>
    <form class="form-stack" data-document-version-form>
        <input type="hidden" name="documentId">
        <label class="drop-zone"><i data-icon="upload"></i><strong>Selecciona un PDF</strong><small>PDF con texto · máximo 25 MB. Se extrae de nuevo el texto de esta versión.</small><input type="file" name="file" accept=".pdf,application/pdf" required></label>
        <label>Nota del cambio<input name="changeNote" maxlength="1000" placeholder="Qué cambió en esta versión"></label>
        <div class="form-actions"><button class="button button-quiet" type="button" data-dismiss>Cancelar</button><button class="button button-primary" type="submit">Cargar versión</button></div>
    </form>
</dialog>
<dialog class="modal modal-wide" id="document-text-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">TEXTO EXTRAÍDO</div><h2>Texto del documento</h2><p class="modal-description" data-document-label></p>
    <pre class="extracted-text" data-extracted-text></pre>
</dialog>
<dialog class="modal modal-pdf" id="document-pdf-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">ARCHIVO ORIGINAL</div><h2>Vista PDF</h2><p class="modal-description" data-document-label></p>
    <div class="pdf-viewer" data-pdf-viewer>
        <p class="pdf-viewer-status" data-pdf-status>Cargando PDF…</p>
        <iframe title="Vista del PDF" data-pdf-frame hidden></iframe>
    </div>
</dialog>
<dialog class="modal" id="document-versions-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">BIBLIOTECA DOCUMENTAL</div><h2>Versiones</h2><p class="modal-description" data-document-label></p>
    <div class="version-list" data-version-list></div>
</dialog>
<dialog class="modal" id="user-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">ADMINISTRACIÓN</div><h2>Crear usuario</h2><p class="modal-description">La persona podrá entrar con este correo y esta contraseña.</p>
    <form class="form-stack" data-user-form>
        <label>Nombre<input name="name" required minlength="2" maxlength="160"></label>
        <label>Correo<input name="email" type="email" required></label>
        <label>Contraseña temporal<input name="password" type="password" required minlength="12"></label>
        <label>Rol<select name="role" required><option value="consultant">Usuario consultor</option><option value="analyst">Especialista / analista</option><option value="records_manager">Responsable documental</option><option value="administrator">Administrador</option></select></label>
        <div class="form-actions"><button class="button button-quiet" type="button" data-dismiss>Cancelar</button><button class="button button-primary" type="submit">Crear usuario</button></div>
    </form>
</dialog>
<dialog class="modal" id="category-modal">
    <form method="dialog" class="modal-close-row"><button class="icon-button" aria-label="Cerrar"><i data-icon="close"></i></button></form>
    <div class="modal-eyebrow">ORGANIZACIÓN</div><h2>Nueva categoría</h2><p class="modal-description">Sirve para agrupar expedientes y documentos.</p>
    <form class="form-stack" data-category-form>
        <label>Nombre<input name="name" required maxlength="120"></label>
        <label>Descripción<textarea name="description" rows="3" maxlength="1000"></textarea></label>
        <div class="form-actions"><button class="button button-quiet" type="button" data-dismiss>Cancelar</button><button class="button button-primary" type="submit">Crear categoría</button></div>
    </form>
</dialog>
<div class="toast-region" aria-live="polite" data-toast-region></div>
</body>
</html>