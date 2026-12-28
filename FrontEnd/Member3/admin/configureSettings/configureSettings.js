// ==========================================
// ADMIN CONFIGURE SETTINGS — REAL-TIME DB
// Persists system settings in MySQL `system_settings` table.
// ==========================================
const API_BASE = "/Uniguard/BackEnd/index.php";

const DEFAULT_SETTINGS = {
  systemName: "UniGuard Security Management System",
  supportEmail: "admin@uniguard.lk",
  timezone: "Asia/Colombo",
  maintenanceMode: false,
  sessionTimeout: "30",
  passwordLength: 8,
  require2fa: true,
  lockoutAttempts: "5",
  emailIncidents: true,
  smsLogins: false,
  dailySummary: true,
  emailEnabled: true,
  smtpHost: "smtp.gmail.com",
  smtpPort: "587",
  smtpUser: "",
  smtpPass: "",
  smtpFromEmail: "noreply@uniguard.lk",
  smtpFromName: "UniGuard Security - University of Colombo",
  smsEnabled: true,
  smsProvider: "sandbox",
  smsUserId: "",
  smsApiKey: "",
  smsSenderId: "UniGuard"
};

document.addEventListener("DOMContentLoaded", async () => {
  startLiveClock();
  loadUserProfile();
  await fetchSettingsFromDB();
  await loadCommLogs();
});

function loadUserProfile() {
  const user = (typeof Auth !== 'undefined' && Auth.getCurrentUser) ? Auth.getCurrentUser() : null;
  const welcomeNameElem = document.getElementById("topbar-welcome-name") || document.querySelector(".welcome-name");
  const userNameElem = document.getElementById("topbar-user-name") || document.querySelector(".user-name");
  const userRoleElem = document.getElementById("topbar-user-role") || document.querySelector(".user-role");
  const avatarElem = document.getElementById("topbar-avatar") || document.querySelector(".avatar-letter");

  if (user) {
    const fullName = `${user.fname || ''} ${user.lname || ''}`.trim() || user.username || "Admin";
    const welcomeName = user.fname || user.username || "Admin";
    const initial = (fullName.charAt(0) || "A").toUpperCase();

    if (welcomeNameElem) welcomeNameElem.textContent = welcomeName;
    if (userNameElem) userNameElem.textContent = fullName;
    if (userRoleElem) userRoleElem.textContent = (user.role || "ADMIN").toUpperCase();
    if (avatarElem) avatarElem.textContent = initial;
  } else {
    if (welcomeNameElem) welcomeNameElem.textContent = "Admin";
    if (userNameElem) userNameElem.textContent = "System Admin";
    if (userRoleElem) userRoleElem.textContent = "ADMIN";
    if (avatarElem) avatarElem.textContent = "A";
  }
}

function startLiveClock() {
  updateGreeting();
  const updateClock = () => {
    updateGreeting();
    const now = new Date();
    const timeElem = document.getElementById("current-time");
    const dateElem = document.getElementById("current-date");
    if (timeElem && dateElem) {
      timeElem.textContent = now.toLocaleTimeString('en-US', { hour12: true });
      dateElem.textContent = now.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }
  };
  updateClock();
  setInterval(updateClock, 1000);
}

async function fetchSettingsFromDB() {
  try {
    const res = await fetch(`${API_BASE}?action=get_system_settings`);
    const json = await res.json();
    if (res.ok && json.status === "success" && json.data) {
      loadSettingsIntoForm(Object.assign({}, DEFAULT_SETTINGS, json.data));
      return;
    }
  } catch (err) {
    console.error("Failed to fetch system settings:", err);
  }
  loadSettingsIntoForm(DEFAULT_SETTINGS);
}

function loadSettingsIntoForm(settings) {
  document.getElementById("setting-system-name").value = settings.systemName;
  document.getElementById("setting-support-email").value = settings.supportEmail;
  document.getElementById("setting-timezone").value = settings.timezone;
  document.getElementById("setting-maintenance-mode").checked = Boolean(settings.maintenanceMode);
  document.getElementById("setting-session-timeout").value = String(settings.sessionTimeout);
  document.getElementById("setting-password-length").value = settings.passwordLength;
  document.getElementById("setting-2fa").checked = Boolean(settings.require2fa);
  document.getElementById("setting-lockout-attempts").value = String(settings.lockoutAttempts);
  document.getElementById("setting-email-incidents").checked = Boolean(settings.emailIncidents);
  document.getElementById("setting-sms-logins").checked = Boolean(settings.smsLogins);
  document.getElementById("setting-daily-summary").checked = Boolean(settings.dailySummary);

  const setVal = (id, v) => { const el = document.getElementById(id); if (el) el.value = v ?? ""; };
  const setChk = (id, v) => { const el = document.getElementById(id); if (el) el.checked = Boolean(v); };
  setChk("setting-email-enabled", settings.emailEnabled !== false);
  setVal("setting-smtp-host", settings.smtpHost || "smtp.gmail.com");
  setVal("setting-smtp-port", settings.smtpPort || "587");
  setVal("setting-smtp-user", settings.smtpUser || "");
  setVal("setting-smtp-pass", settings.smtpPass || "");
  setVal("setting-smtp-from-name", settings.smtpFromName || "UniGuard Security - University of Colombo");
  setVal("setting-smtp-from-email", settings.smtpFromEmail || "noreply@uniguard.lk");
  setChk("setting-sms-enabled", settings.smsEnabled !== false);
  setVal("setting-sms-provider", settings.smsProvider || "sandbox");
  setVal("setting-sms-userid", settings.smsUserId || "");
  setVal("setting-sms-apikey", settings.smsApiKey || "");
  setVal("setting-sms-senderid", settings.smsSenderId || "UniGuard");
}

function readSettingsFromForm() {
  const getVal = (id, fallback = "") => { const el = document.getElementById(id); return el ? el.value.trim() : fallback; };
  const getChk = (id, fallback = false) => { const el = document.getElementById(id); return el ? el.checked : fallback; };
  return {
    systemName: document.getElementById("setting-system-name").value.trim(),
    supportEmail: document.getElementById("setting-support-email").value.trim(),
    timezone: document.getElementById("setting-timezone").value,
    maintenanceMode: document.getElementById("setting-maintenance-mode").checked,
    sessionTimeout: document.getElementById("setting-session-timeout").value,
    passwordLength: parseInt(document.getElementById("setting-password-length").value, 10) || 8,
    require2fa: document.getElementById("setting-2fa").checked,
    lockoutAttempts: document.getElementById("setting-lockout-attempts").value,
    emailIncidents: document.getElementById("setting-email-incidents").checked,
    smsLogins: document.getElementById("setting-sms-logins").checked,
    dailySummary: document.getElementById("setting-daily-summary").checked,
    emailEnabled: getChk("setting-email-enabled", true),
    smtpHost: getVal("setting-smtp-host", "smtp.gmail.com"),
    smtpPort: getVal("setting-smtp-port", "587"),
    smtpUser: getVal("setting-smtp-user", ""),
    smtpPass: getVal("setting-smtp-pass", ""),
    smtpFromName: getVal("setting-smtp-from-name", "UniGuard Security - University of Colombo"),
    smtpFromEmail: getVal("setting-smtp-from-email", "noreply@uniguard.lk"),
    smsEnabled: getChk("setting-sms-enabled", true),
    smsProvider: getVal("setting-sms-provider", "sandbox"),
    smsUserId: getVal("setting-sms-userid", ""),
    smsApiKey: getVal("setting-sms-apikey", ""),
    smsSenderId: getVal("setting-sms-senderid", "UniGuard")
  };
}

async function saveSettings() {
  const settings = readSettingsFromForm();

  if (!settings.systemName) {
    showToast("System name cannot be empty.", true);
    return;
  }
  if (!settings.supportEmail.includes("@")) {
    showToast("Enter a valid support contact email.", true);
    return;
  }

  try {
    const res = await fetch(`${API_BASE}?action=save_system_settings`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(settings)
    });
    const json = await res.json();
    if (res.ok && json.status === "success") {
      showToast(json.message || "Settings saved to database.");
    } else {
      showToast(json.message || "Failed to save settings.", true);
    }
  } catch (err) {
    console.error("Error saving settings:", err);
    showToast("Network error saving settings.", true);
  }
}

async function restoreDefaults() {
  if (!confirm("Restore all settings to their default values? Current database settings will be overwritten.")) return;
  try {
    const res = await fetch(`${API_BASE}?action=reset_system_settings`, { method: "POST" });
    const json = await res.json();
    if (res.ok && json.status === "success" && json.data) {
      loadSettingsIntoForm(json.data);
      showToast(json.message || "Default settings restored.");
    } else {
      showToast(json.message || "Failed to restore defaults.", true);
    }
  } catch (err) {
    showToast("Network error restoring defaults.", true);
  }
}

function showToast(message, isError = false) {
  const toast = document.getElementById("saveToast");
  const text = document.getElementById("saveToastText");
  if (!toast || !text) return;
  text.textContent = message;
  toast.style.background = isError ? "#b91c1c" : "#0f172a";
  toast.classList.add("show");
  clearTimeout(window._toastTimer);
  window._toastTimer = setTimeout(() => toast.classList.remove("show"), 2600);
}

function updateGreeting() {
  const elements = document.querySelectorAll(".welcome-hi");
  if (!elements.length) return;
  const hour = new Date().getHours();
  let greetingText = "Good morning";
  if (hour >= 12 && hour < 17) greetingText = "Good afternoon";
  else if (hour >= 17) greetingText = "Good evening";
  elements.forEach((el) => {
    const text = el.textContent || "";
    el.textContent = greetingText + (text.trim().endsWith(",") ? "," : "");
  });
}

(function() { if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", updateGreeting); } else { updateGreeting(); } })();

async function sendTestComm(channel) {
  const inputId = channel === "sms" ? "test-sms-target" : "test-email-target";
  const target = (document.getElementById(inputId)?.value || "").trim();
  if (!target) {
    showToast(channel === "sms" ? "Enter a phone number to test SMS." : "Enter an email address to test Email.", true);
    return;
  }

  try {
    const res = await fetch(`${API_BASE}?action=send_test_communication`, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ channel, target })
    });
    const json = await res.json();
    if (res.ok && json.status === "success") {
      showToast(json.message || "Test dispatched.");
      await loadCommLogs();
    } else {
      showToast(json.message || "Test delivery failed.", true);
      await loadCommLogs();
    }
  } catch (err) {
    showToast("Network error sending test.", true);
  }
}

async function loadCommLogs() {
  const tbody = document.getElementById("commLogsBody");
  if (!tbody) return;
  const ch = document.getElementById("commLogFilter")?.value || "";

  try {
    const url = `${API_BASE}?action=get_communication_logs&limit=25${ch ? `&channel=${encodeURIComponent(ch)}` : ""}`;
    const res = await fetch(url);
    const json = await res.json();
    const rows = (json.status === "success" && Array.isArray(json.data)) ? json.data : [];

    if (!rows.length) {
      tbody.innerHTML = `<tr><td colspan="6" style="padding:18px;text-align:center;color:#64748b;">No emails or SMS messages logged yet.</td></tr>`;
      return;
    }

    const esc = (s) => String(s == null ? "" : s).replace(/[&<>"']/g, (m) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;" }[m]));
    const eventLabels = {
      otp: "OTP Verification",
      visitor_pass: "Visitor Pass",
      critical_incident: "Critical Incident",
      night_vehicle_pass: "Night Vehicle Pass",
      welcome_account: "Officer Welcome",
      test: "Admin Test"
    };

    tbody.innerHTML = rows.map((r) => {
      const isSms = r.channel === "sms";
      const chBadge = isSms
        ? `<span style="background:#e0f2fe;color:#0369a1;padding:2px 8px;border-radius:4px;font-weight:700;font-size:0.72rem;">SMS</span>`
        : `<span style="background:#eff6ff;color:#1e40af;padding:2px 8px;border-radius:4px;font-weight:700;font-size:0.72rem;">EMAIL</span>`;
      const stStyle = r.status === "sent"
        ? "background:#dcfce7;color:#166534;"
        : (r.status === "failed" ? "background:#fee2e2;color:#b91c1c;" : "background:#f1f5f9;color:#475569;");
      const preview = r.subject ? `${r.subject}` : (r.body || "").slice(0, 75);
      return `
        <tr style="border-bottom:1px solid #f1f5f9;">
          <td style="padding:10px 14px;">${chBadge}</td>
          <td style="padding:10px 14px;font-weight:600;color:#0f172a;">${esc(eventLabels[r.event_type] || r.event_type)}</td>
          <td style="padding:10px 14px;">${esc(r.recipient)}</td>
          <td style="padding:10px 14px;color:#475569;max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="${esc(r.body || "")}">${esc(preview)}</td>
          <td style="padding:10px 14px;"><span style="${stStyle}padding:2px 8px;border-radius:4px;font-weight:600;font-size:0.72rem;">${esc(r.status)} (${esc(r.provider)})</span></td>
          <td style="padding:10px 14px;color:#64748b;white-space:nowrap;">${esc(r.created_at)}</td>
        </tr>
      `;
    }).join("");
  } catch (err) {
    tbody.innerHTML = `<tr><td colspan="6" style="padding:18px;text-align:center;color:#b91c1c;">Failed to load delivery logs.</td></tr>`;
  }
}
