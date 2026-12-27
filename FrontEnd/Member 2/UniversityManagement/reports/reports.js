/**
 * UniGuard University Management — Executive Automated AI Security Reports
 * Pure Vanilla JS (Zero Frameworks).
 * Displays high-level campus security overview (Critical Incidents, Total Incidents,
 * Campus Events, Access Passes, Incident Trends, and Executive AI Summary).
 */
document.addEventListener('DOMContentLoaded', async function () {
  initUmProfile();

  if (window.UniGuardAutoReports) {
    window.UniGuardAutoReports.init({
      role: 'um',
    });
  }
});

async function initUmProfile() {
  try {
    if (window.Auth) {
      let u = window.Auth.getCurrentUser();
      if (!u && typeof window.Auth.checkAuth === 'function') {
        u = await window.Auth.checkAuth();
      }
      if (u) {
        const fname = (u.fname || '').trim();
        const lname = (u.lname || '').trim();
        const fullName = (fname || lname) ? (fname + ' ' + lname).trim() : (u.username || 'University Management');

        const greetEl = document.getElementById('umGreetingName');
        const profNameEl = document.getElementById('umProfileName');
        const avatarEl = document.getElementById('umProfileAvatar');

        if (greetEl) greetEl.textContent = fname || fullName;
        if (profNameEl) profNameEl.textContent = fullName;
        if (avatarEl && (u.profile_picture || (u.meta_data && u.meta_data.profile_picture))) {
          avatarEl.src = u.profile_picture || u.meta_data.profile_picture;
        }
      }
    }
  } catch (e) {
    console.warn('Could not load auth profile in UM reports:', e);
  }
}
