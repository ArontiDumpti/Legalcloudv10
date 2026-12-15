import { icon, drawIcons } from './icons';
import { escapeHtml, formatWhen, initials } from './format';
import { allowedViews, apiMode, can, cases, roleDescription, roleLabel, state } from './store';

export function applyRoleNav() {
	const allowed = new Set(allowedViews());
	document.querySelectorAll('.side-nav [data-nav]').forEach((button) => { button.hidden = !allowed.has(button.dataset.nav); });
	const adminLabel = document.querySelector('.nav-label-spaced');
	if (adminLabel) adminLabel.hidden = !['users', 'audit'].some((view) => allowed.has(view));
	const search = document.querySelector('.global-search');
	if (search) search.hidden = !can('search.use');
}

/** @param {'landing'|'login'|'app'} mode */
export function showGate(mode) {
	const landing = document.querySelector('[data-landing]');
	const gate = document.querySelector('[data-auth-gate]');
	const shell = document.querySelector('.app-shell');
	const isLanding = mode === 'landing';
	const isLogin = mode === 'login';
	const isApp = mode === 'app';
	if (landing) landing.hidden = !isLanding;
	if (gate) gate.hidden = !isLogin;
	if (shell) shell.hidden = !isApp;
	document.documentElement.classList.toggle('is-landing', isLanding);
	if (isLogin) {
		const email = gate?.querySelector('form:not([hidden]) input[name="email"]');
		window.setTimeout(() => email?.focus(), 0);
	}
}

export function showAuth(visible) {
	showGate(visible ? 'login' : 'app');
}

export function showLanding() {
	showGate('landing');
}
export function paintChrome() {
	const organization = state.organization?.name || 'Tu institución';
	const user = state.user;
	const roleKey = user?.role || '';
	const roleName = roleLabel[roleKey] || 'Sin rol';
	const roleDetail = roleDescription[roleKey] || 'Rol en la institución';
	document.querySelector('[data-workspace-name]').textContent = organization;
	document.querySelector('[data-org-label]').textContent = organization;
	const workspaceIcon = document.querySelector('[data-workspace-icon]');
	const iconName = ['building', 'balance', 'shield', 'landmark', 'book', 'folder', 'users', 'seal'].includes(state.organization?.icon)
		? state.organization.icon
		: 'building';
	if (workspaceIcon) workspaceIcon.dataset.icon = iconName;
	const planName = { free: 'Free', pro: 'Pro', enterprise: 'Enterprise' }[state.organization?.plan] || 'Free';
	const workspacePlan = document.querySelector('[data-workspace-plan]');
	if (workspacePlan) workspacePlan.textContent = planName;
	const workspaceMeta = document.querySelector('[data-workspace-meta]');
	if (workspaceMeta) workspaceMeta.textContent = 'Espacio de trabajo';
	document.querySelector('[data-profile-name]').textContent = user?.name || 'Usuario en sesión';
	document.querySelector('[data-profile-role]').textContent = roleDetail !== roleName ? `${roleName} · ${roleDetail}` : roleDetail;
	const profileAvatar = document.querySelector('[data-profile-avatar]');
	if (profileAvatar) profileAvatar.textContent = user?.name ? initials(user.name) : 'LC';
	applyRoleNav();
	document.querySelector('[data-case-count]').textContent = String(cases.length);
	document.querySelector('[data-today]').textContent = new Date().toLocaleDateString('es', { weekday: 'long', day: 'numeric', month: 'short' });
	const logout = document.querySelector('[data-logout]');
	if (logout) logout.hidden = apiMode === 'demo';
	const unread = state.notifications.filter((item) => !item.readAt).length;
	document.querySelector('[data-notification-count]').textContent = unread ? `${unread} nuevas` : 'Al día';
	document.querySelector('[data-notification-dot]') || document.querySelector('.notification-dot')?.toggleAttribute('hidden', apiMode !== 'demo' && unread === 0);
	const list = document.querySelector('[data-notification-list]');
	if (list && apiMode !== 'demo') {
		list.innerHTML = state.notifications.length ? state.notifications.map((item) => `<div class="notification-item"><span class="notification-icon mint">${icon('scan')}</span><span><strong>${escapeHtml(item.title)}</strong><small>${escapeHtml(item.body || formatWhen(item.createdAt))}</small></span></div>`).join('') : '<div class="empty-state">No hay notificaciones.</div>';
	}
	drawIcons(document.querySelector('#sidebar') || document);
}

export function toast(message) {
	const item = document.createElement('div'); item.className = 'toast'; item.innerHTML = `${icon('check')}<span>${escapeHtml(message)}</span>`;
	document.querySelector('[data-toast-region]').append(item); window.setTimeout(() => item.remove(), 3300);
}

export function closeNavigation() {
    document.querySelector('#sidebar').classList.remove('is-open');
    document.querySelector('[data-scrim]').classList.remove('is-visible');
}
