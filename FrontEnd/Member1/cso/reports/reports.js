/**
 * UniGuard CSO Automated AI Reports Page Entry
 * Pure Vanilla JS — zero frameworks, zero manual report upload workflows.
 * (Live clock & CSO profile header are managed by ../csoHeader.js)
 */
document.addEventListener('DOMContentLoaded', function () {
  if (window.UniGuardAutoReports) {
    window.UniGuardAutoReports.init({
      role: 'cso',
    });
  }
});
