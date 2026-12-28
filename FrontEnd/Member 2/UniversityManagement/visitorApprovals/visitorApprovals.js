// Visitor Approvals - Real-Time Database Integration (University Management)
document.addEventListener("DOMContentLoaded", () => {
  const tableBody = document.getElementById("approvalsTableBody");
  const searchInput = document.getElementById("approvalsSearch");
  const statusFilter = document.getElementById("approvalsStatusFilter");
  const emptyState = document.getElementById("approvalsEmptyState");
  const paginationInfo = document.getElementById("approvalsPaginationInfo");

  // Modal elements
  const modal = document.getElementById("visitorDetailsModal");
  const modalContent = document.getElementById("visitorModalContent");
  const closeModalBtn = document.getElementById("closeVisitorModalBtn");
  const closeModalFooterBtn = document.getElementById("closeVisitorModalFooterBtn");

  let allRequests = [];

  function getStatusBadge(status) {
    const s = (status || "").toLowerCase().trim();
    if (s === "approved") {
      return `<span class="badge badge-success" data-status-cell style="background:#dcfce7; color:#15803d; font-weight:700;">Approved</span>`;
    } else if (s === "forwarded to oic") {
      return `<span class="badge badge-info" data-status-cell style="background:#e0f2fe; color:#0369a1; font-weight:700;">Forwarded to OIC</span>`;
    } else if (s === "pass issued") {
      return `<span class="badge badge-success" data-status-cell style="background:#bbf7d0; color:#166534; font-weight:700;">Pass Issued</span>`;
    } else if (s === "rejected") {
      return `<span class="badge badge-danger" data-status-cell style="background:#fee2e2; color:#b91c1c; font-weight:700;">Rejected</span>`;
    } else {
      return `<span class="badge badge-warning" data-status-cell style="background:#fef3c7; color:#b45309; font-weight:700;">Pending</span>`;
    }
  }

  function renderTable(requests) {
    if (!tableBody) return;
    tableBody.innerHTML = "";

    if (!requests || requests.length === 0) {
      if (emptyState) emptyState.style.display = "block";
      if (paginationInfo) paginationInfo.textContent = "Showing 0 requests";
      return;
    }

    if (emptyState) emptyState.style.display = "none";
    if (paginationInfo) {
      paginationInfo.textContent = `Showing 1–${requests.length} of ${requests.length} requests`;
    }

    requests.forEach((req) => {
      const tr = document.createElement("tr");
      const currentStatus = (req.status || "Pending").toLowerCase().trim();
      tr.dataset.status = currentStatus;
      tr.dataset.id = req.id;

      const isPending = currentStatus === "pending";

      let actionButtons = `
        <div class="row-actions">
          ${isPending ? `
            <button class="icon-btn" title="Approve Request" data-action="approve" data-id="${req.id}" style="color:#10b981;">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="15" height="15"><path d="M20 6 9 17l-5-5"/></svg>
            </button>
            <button class="icon-btn danger" title="Reject Request" data-action="reject" data-id="${req.id}" style="color:#ef4444;">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="15" height="15"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
          ` : ""}
          <button class="icon-btn" title="View Full Details" data-action="view" data-id="${req.id}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="15" height="15"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z"/><circle cx="12" cy="12" r="3"/></svg>
          </button>
        </div>
      `;

      tr.innerHTML = `
        <td class="cell-primary"><strong>${escapeHtml(req.ref_no || "REQ-" + req.id)}</strong></td>
        <td>
          <strong>${escapeHtml(req.full_name || "Visitor")}</strong><br>
          <small style="color:var(--color-text-muted);">NIC: ${escapeHtml(req.nic || "N/A")}</small>
        </td>
        <td>
          <span>${formatDate(req.visit_date)}</span><br>
          <small style="color:var(--color-text-muted);">${formatTime(req.visit_time)}</small>
        </td>
        <td>${escapeHtml(req.department || "Campus")}</td>
        <td>${escapeHtml(req.purpose || "Official Visit")}</td>
        <td>${getStatusBadge(req.status)}</td>
        <td>${actionButtons}</td>
      `;

      tableBody.appendChild(tr);
    });
  }

  function applyFilters() {
    const q = (searchInput?.value || "").toLowerCase().trim();
    const filter = (statusFilter?.value || "all").toLowerCase().trim();

    const filtered = allRequests.filter((r) => {
      const matchSearch =
        !q ||
        (r.ref_no && r.ref_no.toLowerCase().includes(q)) ||
        (r.full_name && r.full_name.toLowerCase().includes(q)) ||
        (r.nic && r.nic.toLowerCase().includes(q)) ||
        (r.department && r.department.toLowerCase().includes(q)) ||
        (r.purpose && r.purpose.toLowerCase().includes(q));

      const rStatus = (r.status || "pending").toLowerCase().trim();
      let matchStatus = true;
      if (filter === "pending") matchStatus = rStatus === "pending";
      else if (filter === "approved") matchStatus = ["approved", "forwarded to oic", "pass issued"].includes(rStatus);
      else if (filter === "rejected") matchStatus = rStatus === "rejected";

      return matchSearch && matchStatus;
    });

    renderTable(filtered);
  }

  async function loadVisitorRequests() {
    try {
      const res = await fetch("/Uniguard/BackEnd/index.php?action=get_visitor_requests");
      const data = await res.json();
      if (res.ok && data.status === "success" && Array.isArray(data.data)) {
        allRequests = data.data;
        const reqCountBadge = document.getElementById("tabRequestsCount");
        if (reqCountBadge) reqCountBadge.textContent = allRequests.length;
        applyFilters();
      } else {
        if (tableBody) tableBody.innerHTML = `<tr><td colspan="7" style="text-align:center; padding:20px; color:#ef4444;">Failed to load visitor requests.</td></tr>`;
      }
    } catch (err) {
      console.error("Error loading visitor requests:", err);
      if (tableBody) tableBody.innerHTML = `<tr><td colspan="7" style="text-align:center; padding:20px; color:#ef4444;">Server error loading visitor requests.</td></tr>`;
    }
  }

  // Handle Approve / Reject / View
  tableBody?.addEventListener("click", async (e) => {
    const btn = e.target.closest("[data-action]");
    if (!btn) return;
    const action = btn.dataset.action;
    const reqId = parseInt(btn.dataset.id, 10);
    const request = allRequests.find((r) => parseInt(r.id, 10) === reqId);

    if (action === "view") {
      if (request) showVisitorModal(request);
      return;
    }

    if (action === "approve") {
      btn.disabled = true;
      try {
        const res = await fetch("/Uniguard/BackEnd/index.php?action=update_visitor_status", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ id: reqId, status: "Approved" })
        });
        const data = await res.json();
        if (res.ok && data.status === "success") {
          if (typeof showToast === "function") showToast("Visitor request approved successfully.", "success");
          await loadVisitorRequests();
        } else {
          alert(data.message || "Failed to approve request.");
          btn.disabled = false;
        }
      } catch (err) {
        console.error("Approval error:", err);
        alert("Server error processing approval.");
        btn.disabled = false;
      }
    } else if (action === "reject") {
      if (!confirm("Are you sure you want to reject this visitor request?")) return;
      btn.disabled = true;
      try {
        const res = await fetch("/Uniguard/BackEnd/index.php?action=update_visitor_status", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ id: reqId, status: "Rejected" })
        });
        const data = await res.json();
        if (res.ok && data.status === "success") {
          if (typeof showToast === "function") showToast("Visitor request rejected.", "error");
          await loadVisitorRequests();
        } else {
          alert(data.message || "Failed to reject request.");
          btn.disabled = false;
        }
      } catch (err) {
        console.error("Rejection error:", err);
        alert("Server error processing rejection.");
        btn.disabled = false;
      }
    }
  });

  function showVisitorModal(r) {
    if (!modal || !modalContent) return;
    modalContent.innerHTML = `
      <div style="background:#f1f5f9; padding:12px; border-radius:8px; border:1px solid #cbd5e1;">
        <span style="font-size:0.75rem; color:#64748b; font-weight:700; text-transform:uppercase;">Pass Reference</span>
        <h2 style="margin:2px 0 0; color:#1e40af; font-size:1.25rem;">${escapeHtml(r.ref_no || "N/A")}</h2>
        <div style="margin-top:6px;">${getStatusBadge(r.status)}</div>
      </div>
      <div><strong>Visitor Name:</strong> ${escapeHtml(r.full_name || "N/A")}</div>
      <div><strong>NIC / ID:</strong> ${escapeHtml(r.nic || "N/A")}</div>
      <div><strong>Contact Number:</strong> ${escapeHtml(r.contact_phone || "N/A")}</div>
      <div><strong>Email:</strong> ${escapeHtml(r.email || "N/A")}</div>
      <div><strong>Target Department:</strong> ${escapeHtml(r.department || "N/A")}</div>
      <div><strong>Purpose of Visit:</strong> ${escapeHtml(r.purpose || "N/A")}</div>
      <div><strong>Visit Schedule:</strong> ${formatDate(r.visit_date)} at ${formatTime(r.visit_time)}</div>
      <div><strong>Vehicle Number:</strong> ${escapeHtml(r.vehicle_no || "None")}</div>
      <div><strong>Additional Notes:</strong> ${escapeHtml(r.notes || "None")}</div>
      ${r.assigned_oic ? `<div><strong>Assigned OIC:</strong> ${escapeHtml(r.assigned_oic.includes("Fernando") ? "Rookantha Gunathilake (Administration Building)" : r.assigned_oic)}</div>` : ""}
      ${r.cso_remarks ? `<div><strong>CSO Remarks:</strong> ${escapeHtml(r.cso_remarks)}</div>` : ""}
      ${r.pass_issued_at ? `<div style="color:#059669;"><strong>Gate Pass Issued:</strong> ${r.pass_issued_at} (by ${escapeHtml(r.issued_by_oic || "OIC")})</div>` : ""}
    `;
    modal.style.display = "flex";
  }

  function closeModal() {
    if (modal) modal.style.display = "none";
  }

  closeModalBtn?.addEventListener("click", closeModal);
  closeModalFooterBtn?.addEventListener("click", closeModal);
  modal?.addEventListener("click", (e) => {
    if (e.target === modal) closeModal();
  });

  searchInput?.addEventListener("input", applyFilters);
  statusFilter?.addEventListener("change", applyFilters);

  function formatDate(d) {
    if (!d) return "N/A";
    try {
      const dt = new Date(d);
      return dt.toLocaleDateString("en-US", { month: "short", day: "numeric", year: "numeric" });
    } catch (e) {
      return d;
    }
  }

  function formatTime(t) {
    if (!t) return "";
    return t.substring(0, 5);
  }

  function escapeHtml(str) {
    if (!str) return "";
    return String(str).replace(/[&<>"']/g, (m) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[m]));
  }

  // Initial load
  loadVisitorRequests();

  /* =========================================================
     REGISTER VISITOR ACCOUNT & REGISTERED VISITORS DIRECTORY
     (University Management creates Visitor account with
      Email = Username and NIC = Default Password)
     ========================================================= */
  const tabRequestsBtn = document.getElementById("tabRequestsBtn");
  const tabVisitorsBtn = document.getElementById("tabVisitorsBtn");
  const tabRequestsCount = document.getElementById("tabRequestsCount");
  const tabVisitorsCount = document.getElementById("tabVisitorsCount");
  const requestsTabSection = document.getElementById("requestsTabSection");
  const visitorsTabSection = document.getElementById("visitorsTabSection");
  const registeredVisitorsBody = document.getElementById("registeredVisitorsTableBody");
  const registeredVisitorsSearch = document.getElementById("registeredVisitorsSearch");
  const registeredVisitorsInfo = document.getElementById("registeredVisitorsInfo");

  const regModal = document.getElementById("registerVisitorModal");
  const openRegBtn = document.getElementById("openRegisterVisitorBtn");
  const closeRegBtn = document.getElementById("closeRegisterVisitorBtn");
  const cancelRegBtn = document.getElementById("cancelRegisterVisitorBtn");
  const regForm = document.getElementById("registerVisitorForm");
  const regError = document.getElementById("rvFormError");
  const regSubmitBtn = document.getElementById("submitRegisterVisitorBtn");

  let registeredVisitors = [];

  function updateTabCounts() {
    if (tabRequestsCount) tabRequestsCount.textContent = allRequests.length;
    if (tabVisitorsCount) tabVisitorsCount.textContent = registeredVisitors.length;
  }

  function switchTab(tab) {
    const showVisitors = tab === "visitors";
    tabRequestsBtn?.classList.toggle("active", !showVisitors);
    tabVisitorsBtn?.classList.toggle("active", showVisitors);
    if (requestsTabSection) requestsTabSection.style.display = showVisitors ? "none" : "block";
    if (visitorsTabSection) visitorsTabSection.style.display = showVisitors ? "block" : "none";
  }

  tabRequestsBtn?.addEventListener("click", () => switchTab("requests"));
  tabVisitorsBtn?.addEventListener("click", () => switchTab("visitors"));

  function renderRegisteredVisitors(list) {
    if (!registeredVisitorsBody) return;
    registeredVisitorsBody.innerHTML = "";

    if (!list || list.length === 0) {
      registeredVisitorsBody.innerHTML = `<tr><td colspan="6" style="text-align:center; padding:24px; color:var(--color-text-muted);">No registered visitor accounts found.</td></tr>`;
      if (registeredVisitorsInfo) registeredVisitorsInfo.textContent = "Showing 0 visitors";
      return;
    }

    list.forEach((v) => {
      const tr = document.createElement("tr");
      const fullName = `${v.fname || ""} ${v.lname || ""}`.trim() || v.username || "Visitor";
      const nic = v.nic || v.nic_passport || (v.meta_data ? v.meta_data.nic : "") || "N/A";
      const phone = v.contact_phone || v.phone || (v.meta_data ? v.meta_data.phone : "") || "—";
      const org = v.organization || "—";
      const isActive = String(v.status || "Active").toLowerCase() === "active";
      const statusBadge = isActive
        ? `<span class="badge badge-success" style="background:#dcfce7; color:#15803d; font-weight:700;">Active</span>`
        : `<span class="badge badge-danger" style="background:#fee2e2; color:#b91c1c; font-weight:700;">${escapeHtml(v.status || "Inactive")}</span>`;

      tr.innerHTML = `
        <td class="cell-primary"><strong>${escapeHtml(fullName)}</strong></td>
        <td><code style="background:#f1f5f9; padding:2px 7px; border-radius:4px; font-weight:700; color:#1e293b;">${escapeHtml(nic)}</code></td>
        <td>${escapeHtml(v.email || v.username || "—")}</td>
        <td>${escapeHtml(phone)}</td>
        <td>${escapeHtml(org)}</td>
        <td>${statusBadge}</td>
      `;
      registeredVisitorsBody.appendChild(tr);
    });

    if (registeredVisitorsInfo) {
      registeredVisitorsInfo.textContent = `Showing 1–${list.length} of ${list.length} registered visitor(s)`;
    }
  }

  function filterRegisteredVisitors() {
    const q = (registeredVisitorsSearch?.value || "").toLowerCase().trim();
    const filtered = registeredVisitors.filter((v) => {
      if (!q) return true;
      const fullName = `${v.fname || ""} ${v.lname || ""}`.toLowerCase();
      const nic = (v.nic || v.nic_passport || "").toLowerCase();
      const email = (v.email || v.username || "").toLowerCase();
      const org = (v.organization || "").toLowerCase();
      return fullName.includes(q) || nic.includes(q) || email.includes(q) || org.includes(q);
    });
    renderRegisteredVisitors(filtered);
  }

  async function loadRegisteredVisitors() {
    try {
      const res = await fetch("/Uniguard/BackEnd/index.php?action=get_users");
      const json = await res.json();
      if (res.ok && json.status === "success" && Array.isArray(json.data)) {
        registeredVisitors = json.data
          .filter((u) => String(u.role || "").toLowerCase().trim() === "visitor")
          .sort((a, b) => Number(b.id) - Number(a.id));
        updateTabCounts();
        filterRegisteredVisitors();
      }
    } catch (err) {
      console.error("Failed to load registered visitors:", err);
    }
  }

  function openRegisterVisitorModal() {
    if (regForm) regForm.reset();
    if (regError) {
      regError.style.display = "none";
      regError.textContent = "";
    }
    if (regModal) regModal.style.display = "flex";
    document.getElementById("rvFirstName")?.focus();
  }

  function closeRegisterVisitorModal() {
    if (regModal) regModal.style.display = "none";
  }

  openRegBtn?.addEventListener("click", openRegisterVisitorModal);
  closeRegBtn?.addEventListener("click", closeRegisterVisitorModal);
  cancelRegBtn?.addEventListener("click", closeRegisterVisitorModal);
  regModal?.addEventListener("click", (e) => {
    if (e.target === regModal) closeRegisterVisitorModal();
  });
  registeredVisitorsSearch?.addEventListener("input", filterRegisteredVisitors);

  regForm?.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (regError) {
      regError.style.display = "none";
      regError.textContent = "";
    }

    const fname = (document.getElementById("rvFirstName")?.value || "").trim();
    const lname = (document.getElementById("rvLastName")?.value || "").trim();
    const nic = (document.getElementById("rvNic")?.value || "").trim().replace(/[\s-]+/g, "").toUpperCase();
    const phone = (document.getElementById("rvPhone")?.value || "").trim();
    const email = (document.getElementById("rvEmail")?.value || "").trim().toLowerCase();
    const organization = (document.getElementById("rvOrganization")?.value || "").trim();
    const vehicleNumber = (document.getElementById("rvVehicle")?.value || "").trim();

    const showErr = (msg) => {
      if (regError) {
        regError.textContent = msg;
        regError.style.display = "block";
      } else {
        alert(msg);
      }
    };

    if (!fname || !lname || !nic || !phone || !email) {
      showErr("Please fill in all required fields (First Name, Last Name, NIC, Contact Phone, and Email).");
      return;
    }

    if (!/^(?:\d{9}[VX]|\d{12})$/.test(nic)) {
      showErr("Invalid NIC format. Enter 9 digits followed by V/X (e.g., 991234567V) or 12 digits (e.g., 200012345678).");
      return;
    }

    const cleanPhone = phone.replace(/[\s\-()]/g, "");
    if (!/^(?:\+94|94|0)?[0-9]{9,10}$/.test(cleanPhone)) {
      showErr("Please enter a valid Sri Lankan contact phone number (e.g., 0771234567).");
      return;
    }

    if (regSubmitBtn) {
      regSubmitBtn.disabled = true;
      regSubmitBtn.textContent = "Registering...";
    }

    try {
      const res = await fetch("/Uniguard/BackEnd/index.php?action=add_user", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          fname,
          lname,
          nic,
          email,
          username: email,
          role: "Visitor",
          status: "Active",
          meta_data: {
            nic,
            nic_passport: nic,
            contact_phone: phone,
            organization,
            vehicle_number: vehicleNumber
          }
        })
      });

      const data = await res.json();
      if (res.ok && data.status === "success") {
        closeRegisterVisitorModal();
        await loadRegisteredVisitors();
        switchTab("visitors");
        alert(
          `Visitor account registered successfully!\n\n` +
          `Visitor Portal Login Credentials:\n` +
          `• Username (Email): ${email}\n` +
          `• Default Password (NIC): ${nic}`
        );
      } else {
        showErr(data.message || "Failed to register visitor account.");
      }
    } catch (err) {
      console.error("Register visitor error:", err);
      showErr("Server connection error. Please try again.");
    } finally {
      if (regSubmitBtn) {
        regSubmitBtn.disabled = false;
        regSubmitBtn.textContent = "Create Visitor Account";
      }
    }
  });

  loadRegisteredVisitors();
});
