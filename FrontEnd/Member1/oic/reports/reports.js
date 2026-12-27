/**
 * UniGuard OIC Automated AI Sector Reports Page Entry
 * Pure Vanilla JS — automatically scoped to the logged-in OIC's assigned sector.
 */
document.addEventListener('DOMContentLoaded', async function () {
  initOicClock();
  const sector = await initOicProfile();

  if (window.UniGuardAutoReports) {
    window.UniGuardAutoReports.init({
      role: 'oic',
      sector: sector,
    });
  }
});

async function initOicProfile() {
  let oicName = 'OIC Officer';
  let sector = 'Main Gate Complex';
  let profilePic = '';

  try {
    if (window.Auth) {
      let u = window.Auth.getCurrentUser();
      if (!u && typeof window.Auth.checkAuth === 'function') {
        u = await window.Auth.checkAuth();
      }
      if (u) {
        const fname = (u.fname || '').trim();
        const lname = (u.lname || '').trim();
        oicName = (fname || lname) ? (fname + ' ' + lname).trim() : (u.username || 'OIC Officer');
        sector = u.assigned_sector || u.sector || u.department || (u.meta_data ? u.meta_data.sector : null) || 'Main Gate Complex';
        profilePic = u.profile_picture || '';
      }
    }
  } catch (e) {
    console.warn('Could not load OIC auth session, using defaults', e);
  }

  const nameEl = document.getElementById('oicDisplayName');
  const profNameEl = document.getElementById('oicProfileName');
  const sectorEl = document.getElementById('oicSectorBadge');
  const avatarEl = document.getElementById('oicAvatarImg');

  if (nameEl) nameEl.textContent = oicName;
  if (profNameEl) profNameEl.textContent = oicName;
  if (sectorEl) sectorEl.textContent = 'OIC - ' + sector.toUpperCase();
  if (avatarEl) {
    avatarEl.src = profilePic || ('https://ui-avatars.com/api/?name=' + encodeURIComponent(oicName) + '&background=0088ff&color=fff');
  }

  return sector;
}

function initOicClock() {
  const timeEl = document.getElementById('current-time');
  const dateEl = document.getElementById('current-date');
  function tick() {
    const now = new Date();
    if (timeEl) {
      timeEl.textContent = now.toLocaleTimeString('en-US', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
      });
    }
    if (dateEl) {
      dateEl.textContent = now.toLocaleDateString('en-US', {
        weekday: 'long',
        month: 'short',
        day: '2-digit',
        year: 'numeric',
      }).toUpperCase();
    }
  }
  tick();
  setInterval(tick, 1000);
}
