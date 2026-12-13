// Layer: Presentation.
(() => {
  const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  const today = new Date();
  const todayKey = toDateKey(today);
  const state = {
    assistants: [],
    schedules: [],
    attendance: [],
    report: null,
  };
  let csrf = '';
  let currentUser = null;
  let studentData = null;
  let editing = null;
  let toastTimer = null;
  let authMode = 'login';
  const $ = (selector) => document.querySelector(selector);
  const $$ = (selector) => [...document.querySelectorAll(selector)];
  const backdrop = $('#modal-backdrop');
  const form = $('#modal-form');
  const iconPaths = {
    overview: '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="5" rx="1"/><rect x="13" y="10" width="8" height="11" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/>',
    attendance: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    assistants: '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    schedules: '<rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    reports: '<path d="M3 3v18h18M18 17V9M13 17V5M8 17v-3"/>',
    trend: '<path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    chevron: '<path d="m9 18 6-6-6-6"/>',
    more: '<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>',
    check: '<path d="m5 12 4 4L19 6"/>',
    alert: '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/>',
    menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
    logout: '<path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>',
    sparkles: '<path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3ZM19 14l1.1 2.9L23 18l-2.9 1.1L19 22l-1.1-2.9L15 18l2.9-1.1L19 14ZM5 2l.8 2.2L8 5l-2.2.8L5 8l-.8-2.2L2 5l2.2-.8L5 2Z"/>',
    download: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
    printer: '<path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/>',
    close: '<path d="m18 6-12 12M6 6l12 12"/>',
  };

  // Returns a small inline Lucide-style SVG icon.
  function icon(name) {
    return `<svg class="icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">${iconPaths[name]}</svg>`;
  }

  // Replaces decorative text symbols with inline SVG icons.
  function installIcons() {
    const navigationIcons = ['overview', 'attendance', 'assistants', 'schedules', 'reports'];
    $$('.nav-icon').forEach((element, index) => {
      element.innerHTML = icon(navigationIcons[index]);
    });
    const statIcons = [
      ['.stat-icon.violet', 'assistants'],
      ['.stat-icon.blue', 'attendance'],
      ['.stat-icon.amber', 'trend'],
      ['.stat-icon.mint', 'attendance'],
    ];
    statIcons.forEach(([selector, name]) => {
      const element = $(selector);
      if (element) {
        element.innerHTML = icon(name);
      }
    });
    $$('.empty-icon').forEach((element) => {
      element.innerHTML = icon('attendance');
    });
    $$('.search-wrap > span').forEach((element) => {
      element.innerHTML = icon('search');
    });
    $$('.button-icon').forEach((element) => {
      element.innerHTML = icon(element.closest('[data-nav]') ? 'chevron' : 'plus');
    });
    $('#menu-toggle').innerHTML = icon('menu');
    $('#logout').innerHTML = icon('logout');
    $('#modal-close').innerHTML = icon('close');
    $('.icon-button.subtle').innerHTML = icon('chevron');
    $('.wave').innerHTML = icon('sparkles');
    $('.footer-spark').innerHTML = icon('sparkles');
    $('#print-report').innerHTML = `${icon('printer')} Print report`;
    $('#export-csv').innerHTML = `${icon('download')} Export CSV`;
  }

  // Converts a Date to the local YYYY-MM-DD format used by the API.
  function toDateKey(date) {
    const adjusted = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
    return adjusted.toISOString().slice(0, 10);
  }

  // Escapes values before inserting them into HTML templates.
  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;',
    })[character]);
  }

  // Calls a JSON API route and displays server errors to the caller.
  async function request(action, options = {}) {
    const method = options.method || 'GET';
    const query = new URLSearchParams({ action, ...(options.query || {}) });
    const response = await fetch(`api.php?${query}`, {
      method,
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': csrf,
      },
      body: method === 'GET' ? undefined : JSON.stringify(options.body || {}),
      credentials: 'same-origin',
    });
    const responseText = await response.text();
    let result;
    try {
      result = JSON.parse(responseText);
    } catch {
      throw new Error(
        'The app server returned PHP or HTML instead of the API response. Start Apache and MySQL in WampServer or XAMPP, then open the project through http://localhost/ITPC9/.'
      );
    }
    if (result.csrf) {
      csrf = result.csrf;
    }
    if (!response.ok) {
      throw new Error(result.error || 'The request could not be completed.');
    }
    return result;
  }

  // Displays a temporary message, including errors returned by the server.
  function showToast(message) {
    const element = $('#toast');
    element.textContent = message;
    element.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => element.classList.remove('show'), 3200);
  }

  // Formats a stored 24-hour time for display.
  function formatTime(value) {
    if (!value) {
      return '—';
    }
    const [hour, minute] = value.split(':').map(Number);
    return `${hour % 12 || 12}:${String(minute).padStart(2, '0')} ${hour >= 12 ? 'PM' : 'AM'}`;
  }

  // Formats a stored date for display.
  function formatDate(value) {
    if (!value) {
      return '—';
    }
    return new Date(`${value}T12:00:00`).toLocaleDateString('en-US', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
    });
  }

  // Returns one assistant from the locally cached assistant list.
  function findAssistant(studentNo) {
    return state.assistants.find((assistant) => assistant.id === studentNo);
  }

  // Returns a schedule by database identifier.
  function findSchedule(id) {
    return state.schedules.find((schedule) => String(schedule.id) === String(id));
  }

  // Builds the full name displayed for an assistant.
  function assistantName(assistant) {
    return assistant ? `${assistant.first} ${assistant.last}` : 'Unknown assistant';
  }

  // Builds initials for an assistant avatar.
  function assistantInitials(assistant) {
    return assistant ? `${assistant.first[0]}${assistant.last[0]}` : '?';
  }

  // Builds a reusable attendance status badge.
  function statusBadge(status) {
    return `<span class="badge ${escapeHtml(String(status || '').toLowerCase())}">${escapeHtml(status)}</span>`;
  }

  // Builds an assistant cell for attendance tables.
  function assistantCell(assistant, detail = '') {
    return `<div class="person-cell"><span class="mini-avatar">${escapeHtml(assistantInitials(assistant))}</span><span>${escapeHtml(assistantName(assistant))}${detail ? `<small class="person-meta">${escapeHtml(detail)}</small>` : ''}</span></div>`;
  }

  // Fetches the named list and updates only that cached list.
  async function refreshList(name) {
    const placeholders = {
      assistants: '<article class="assistant-card"><div class="skeleton" style="height:50px"></div><div class="skeleton" style="height:96px;margin-top:18px"></div></article>'.repeat(3),
      schedules: '<article class="shift-card"><div class="skeleton" style="height:22px"></div><div class="skeleton" style="height:42px;margin-top:14px"></div></article>'.repeat(3),
      attendance: '<tr><td colspan="8"><div class="skeleton" style="height:34px"></div></td></tr>'.repeat(5),
    };
    const target = {
      assistants: $('#assistant-grid'),
      schedules: $('#schedule-grid'),
      attendance: $('#attendance-rows'),
    }[name];
    target.setAttribute('aria-busy', 'true');
    target.innerHTML = placeholders[name];
    try {
      const result = await request(name);
      state[name] = result.data;
      renderAll();
    } catch (error) {
      renderAll();
      throw error;
    } finally {
      target.removeAttribute('aria-busy');
    }
  }

  // Refreshes assistant data after assistant operations.
  async function refreshAssistants() {
    await refreshList('assistants');
  }

  // Refreshes schedule data after schedule operations.
  async function refreshSchedules() {
    await refreshList('schedules');
  }

  // Refreshes attendance data after time record operations.
  async function refreshAttendance() {
    await refreshList('attendance');
  }

  // Loads a report using the currently selected filter values.
  async function refreshReport() {
    $('#report-rows').innerHTML = '<tr><td colspan="7"><div class="skeleton" style="height:34px"></div></td></tr>'.repeat(4);
    $('#report-summary-rows').innerHTML = '<tr><td colspan="6"><div class="skeleton" style="height:34px"></div></td></tr>'.repeat(3);
    const query = {};
    if ($('#report-from').value) {
      query.from = $('#report-from').value;
    }
    if ($('#report-to').value) {
      query.to = $('#report-to').value;
    }
    if ($('#report-assistant').value !== 'all') {
      query.assistantId = $('#report-assistant').value;
    }
    try {
      const result = await request('report', { query });
      state.report = result.data;
      renderReport();
    } catch (error) {
      renderReport();
      throw error;
    }
  }

  // Displays dashboard totals and recent activity from server data.
  function renderOverview() {
    const active = state.assistants.filter((assistant) => assistant.status === 'Active');
    const todayRows = state.attendance.filter((record) => record.date === todayKey);
    const present = todayRows.filter((record) => record.status === 'Present' || record.status === 'Late');
    $('#stat-assistants').textContent = active.length;
    $('#stat-present').textContent = present.length;
    $('#stat-late').textContent = todayRows.filter((record) => record.status === 'Late').length;
    $('#nav-today').textContent = todayRows.length;
    const weekStart = new Date(today);
    weekStart.setDate(weekStart.getDate() - 6);
    const weekKey = toDateKey(weekStart);
    const minutes = state.attendance
      .filter((record) => record.date >= weekKey && record.date <= todayKey && record.timeIn && record.timeOut)
      .reduce((total, record) => total + duration(record.timeIn, record.timeOut), 0);
    $('#stat-hours').innerHTML = `${(minutes / 60).toFixed(1)}<span class="value-unit">h</span>`;

    const todayRowsSorted = [...todayRows].sort((left, right) => (left.timeIn || '').localeCompare(right.timeIn || ''));
    $('#overview-rows').innerHTML = todayRowsSorted.slice(0, 5).map((record) => {
      const assistant = findAssistant(record.assistantId);
      const schedule = findSchedule(record.scheduleId);
      return `<tr><td>${assistantCell(assistant, assistant?.id)}</td><td>${schedule ? `${formatTime(schedule.in)} – ${formatTime(schedule.out)}` : '—'}</td><td>${formatTime(record.timeIn)}</td><td>${statusBadge(record.status)}</td></tr>`;
    }).join('');
    $('#overview-empty').classList.toggle('show', todayRowsSorted.length === 0);

    const weekday = dayNames[today.getDay()];
    const shifts = state.schedules
      .filter((schedule) => schedule.day === weekday && findAssistant(schedule.assistantId)?.status === 'Active')
      .sort((left, right) => left.in.localeCompare(right.in));
    $('#today-schedules').innerHTML = shifts.length
      ? shifts.map((schedule) => {
        const assistant = findAssistant(schedule.assistantId);
        return `<div class="schedule-item"><div class="schedule-time">${formatTime(schedule.in)}</div><div class="schedule-line"></div><div class="schedule-person"><strong>${escapeHtml(assistantName(assistant))}</strong><small>${escapeHtml((assistant?.course || '').replace(/^BS /, ''))}</small></div><span class="schedule-chip">${formatTime(schedule.out)}</span></div>`;
      }).join('')
      : '<div class="empty-state show"><strong>No shifts today</strong><p>Enjoy the quiet day.</p></div>';

    const recent = [...state.attendance]
      .sort((left, right) => `${right.date}${right.timeIn || ''}`.localeCompare(`${left.date}${left.timeIn || ''}`))
      .slice(0, 3);
    $('#activity-list').innerHTML = recent.length
      ? recent.map((record) => {
        const assistant = findAssistant(record.assistantId);
        return `<div class="activity-row"><span class="activity-icon">${icon(record.status === 'Late' ? 'alert' : 'check')}</span><div class="activity-copy"><strong>${escapeHtml(assistantName(assistant))} checked in</strong><small>${escapeHtml(record.status)} · ${formatTime(record.timeIn)}${record.minutesLate ? ` · ${record.minutesLate} min late` : ''}</small></div><span class="activity-time">${record.date === todayKey ? 'Today' : formatDate(record.date)}</span></div>`;
      }).join('')
      : '<div class="empty-state show"><p>New check-ins will appear here.</p></div>';
  }

  // Displays attendance records with the current local filters.
  function renderAttendance() {
    const search = $('#attendance-search').value.toLowerCase();
    const date = $('#attendance-date').value;
    const status = $('#attendance-filter').value;
    const rows = state.attendance.filter((record) => {
      const assistant = findAssistant(record.assistantId);
      const matchesDate = !date || record.date === date;
      const matchesStatus = status === 'all' || record.status === status;
      const matchesSearch = !search || `${assistantName(assistant)} ${assistant?.id || ''}`.toLowerCase().includes(search);
      return matchesDate && matchesStatus && matchesSearch;
    });
    $('#attendance-rows').innerHTML = rows.map((record) => {
      const assistant = findAssistant(record.assistantId);
      const schedule = findSchedule(record.scheduleId);
      return `<tr><td>${assistantCell(assistant, assistant?.id)}</td><td>${formatDate(record.date)}</td><td>${schedule ? `${formatTime(schedule.in)} – ${formatTime(schedule.out)}` : '—'}</td><td>${formatTime(record.timeIn)}</td><td>${formatTime(record.timeOut)}</td><td>${record.minutesLate ? `${record.minutesLate} min` : '—'}</td><td>${statusBadge(record.status)}</td><td><button class="icon-button" data-edit-att="${record.id}" title="Edit record" aria-label="Edit attendance">${icon('more')}</button></td></tr>`;
    }).join('');
    $('#attendance-empty').classList.toggle('show', rows.length === 0);
  }

  // Displays assistant cards using the current search and status filters.
  function renderAssistants() {
    const search = $('#assistant-search').value.toLowerCase();
    const status = $('#assistant-filter').value;
    const rows = state.assistants.filter((assistant) => {
      const matchesStatus = status === 'all' || assistant.status === status;
      const text = `${assistantName(assistant)} ${assistant.id} ${assistant.course}`.toLowerCase();
      return matchesStatus && (!search || text.includes(search));
    });
    const selectedReportAssistant = $('#report-assistant').value || 'all';
    $('#report-assistant').innerHTML = '<option value="all">All assistants</option>' + state.assistants
      .map((assistant) => `<option value="${escapeHtml(assistant.id)}">${escapeHtml(assistantName(assistant))}</option>`)
      .join('');
    $('#report-assistant').value = [...$('#report-assistant').options]
      .some((option) => option.value === selectedReportAssistant)
      ? selectedReportAssistant
      : 'all';
    $('#assistant-grid').innerHTML = rows.map((assistant) => `
      <article class="assistant-card">
        <div class="assistant-card-head">
          <span class="mini-avatar">${escapeHtml(assistantInitials(assistant))}</span>
          <div class="assistant-info"><strong>${escapeHtml(assistantName(assistant))}</strong><small>${escapeHtml(assistant.id)}</small></div>
          <button class="icon-button more-button" data-edit-assistant="${escapeHtml(assistant.id)}" aria-label="Edit ${escapeHtml(assistantName(assistant))}">${icon('more')}</button>
        </div>
        <div class="assistant-data">
          <div><div class="data-label">COURSE</div><div class="data-value">${escapeHtml(assistant.course)}</div></div>
          <div><div class="data-label">YEAR LEVEL</div><div class="data-value">Year ${escapeHtml(assistant.year)}</div></div>
          <div><div class="data-label">CONTACT NUMBER</div><div class="data-value">${escapeHtml(assistant.contact || '—')}</div></div>
          <div><div class="data-label">STATUS</div><div class="data-value">${statusBadge(assistant.status)}</div></div>
        </div>
        <div class="assistant-footer"><small>${state.schedules.filter((schedule) => schedule.assistantId === assistant.id).length} scheduled shifts</small><button class="text-button" data-edit-assistant="${escapeHtml(assistant.id)}">Edit profile</button></div>
      </article>`).join('') || '<div class="empty-state show"><strong>No assistants found</strong><p>Adjust your search or add a student assistant.</p></div>';
  }

  // Displays schedule cards using the current search and weekday filters.
  function renderSchedules() {
    const search = $('#schedule-search').value.toLowerCase();
    const day = $('#schedule-day').value;
    const rows = state.schedules.filter((schedule) => {
      const assistant = findAssistant(schedule.assistantId);
      const matchesDay = day === 'all' || schedule.day === day;
      const matchesSearch = !search || `${assistantName(assistant)} ${assistant?.id || ''}`.toLowerCase().includes(search);
      return matchesDay && matchesSearch;
    }).sort((left, right) => dayNames.indexOf(left.day) - dayNames.indexOf(right.day) || left.in.localeCompare(right.in));
    $('#schedule-grid').innerHTML = rows.map((schedule) => {
      const assistant = findAssistant(schedule.assistantId);
      return `<article class="shift-card"><div class="shift-head"><strong>${escapeHtml(schedule.day)} <span>${escapeHtml(assistantName(assistant))}</span></strong><button class="icon-button" data-edit-schedule="${schedule.id}" aria-label="Edit schedule">${icon('more')}</button></div><div class="shift-details"><span class="shift-detail">${formatTime(schedule.in)} – ${formatTime(schedule.out)}</span><span class="shift-detail">${escapeHtml(assistant?.id || 'No ID')}</span><span class="shift-detail">${escapeHtml(assistant?.course || '')}</span></div></article>`;
    }).join('') || '<div class="empty-state show"><strong>No shifts found</strong><p>Add a schedule to build your weekly roster.</p></div>';
  }

  // Displays server-computed report totals, summary rows, and detail rows.
  function renderReport() {
    const report = state.report;
    if (!report) {
      return;
    }
    $('#report-present').textContent = report.totals.present;
    $('#report-late').textContent = report.totals.late;
    $('#report-absent').textContent = report.totals.absent;
    $('#report-minutes-late').textContent = report.totals.minutesLate;
    const from = $('#report-from').value;
    const to = $('#report-to').value;
    const caption = `${from ? formatDate(from) : 'All dates'} – ${to ? formatDate(to) : 'Today'}`;
    $('#report-caption').textContent = caption;
    $('#report-summary-caption').textContent = caption;
    $('#report-rows').innerHTML = report.records.map((record) => {
      const assistant = findAssistant(record.assistantId);
      const schedule = findSchedule(record.scheduleId);
      return `<tr><td>${assistantCell(assistant, assistant?.id)}</td><td>${formatDate(record.date)}</td><td>${schedule ? `${formatTime(schedule.in)} – ${formatTime(schedule.out)}` : '—'}</td><td>${formatTime(record.timeIn)}</td><td>${formatTime(record.timeOut)}</td><td>${record.minutesLate ? `${record.minutesLate} min` : '—'}</td><td>${statusBadge(record.status)}</td></tr>`;
    }).join('');
    $('#report-empty').classList.toggle('show', report.records.length === 0);
    $('#report-summary-rows').innerHTML = report.summary.map((assistant) => `
      <tr><td>${escapeHtml(assistant.name)}</td><td>${escapeHtml(assistant.assistantId)}</td>
      <td>${assistant.present}</td><td>${assistant.late}</td><td>${assistant.absent}</td>
      <td>${assistant.minutesLate}</td></tr>`).join('');
    $('#report-summary-empty').classList.toggle('show', report.summary.length === 0);
  }

  // Computes elapsed work minutes for display only.
  function duration(timeIn, timeOut) {
    if (!timeIn || !timeOut) {
      return 0;
    }
    const [inHour, inMinute] = timeIn.split(':').map(Number);
    const [outHour, outMinute] = timeOut.split(':').map(Number);
    return Math.max(0, outHour * 60 + outMinute - inHour * 60 - inMinute);
  }

  // Renders all cached presentation lists.
  function renderAll() {
    renderOverview();
    renderAttendance();
    renderAssistants();
    renderSchedules();
    renderReport();
  }

  // Switches the visible admin workspace section.
  function showView(name) {
    $$('.view').forEach((view) => view.classList.toggle('active', view.id === `view-${name}`));
    $$('.nav-link').forEach((button) => button.classList.toggle('active', button.dataset.view === name));
    $('#crumb').textContent = {
      overview: 'Overview',
      attendance: 'Attendance',
      assistants: 'Assistants',
      schedules: 'Schedules',
      reports: 'Reports',
    }[name];
    $('#sidebar').classList.remove('open');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  // Displays the signed-in assistant's own schedule, history, and clock controls.
  function renderStudentWorkspace(data) {
    studentData = data;
    $('#app-shell').hidden = true;
    $('#auth-screen').hidden = true;
    $('#student-shell').hidden = false;
    const assistant = data.assistant;
    $('#student-user-name').textContent = currentUser.username;
    $('#student-name').textContent = `${assistant.first} ${assistant.last}`;
    $('#student-course').textContent = assistant.status === 'Active'
      ? `${assistant.course} · Year ${assistant.year}`
      : '';
    $('#student-approval').hidden = assistant.status === 'Active';
    $('#student-schedules').innerHTML = data.schedules.map((schedule) => `
      <article class="shift-card"><div class="shift-head"><strong>${escapeHtml(schedule.day)}</strong></div>
      <div class="shift-details"><span class="shift-detail">${formatTime(schedule.in)} – ${formatTime(schedule.out)}</span></div></article>`).join('')
      || '<div class="empty-state show"><strong>No schedule assigned</strong><p>Contact your administrator for your shift schedule.</p></div>';
    $('#student-attendance').innerHTML = data.attendance.map((record) => {
      const schedule = data.schedules.find((item) => String(item.id) === String(record.scheduleId));
      return `<tr><td>${formatDate(record.date)}</td><td>${schedule ? `${formatTime(schedule.in)} – ${formatTime(schedule.out)}` : '—'}</td><td>${formatTime(record.timeIn)}</td><td>${formatTime(record.timeOut)}</td><td>${record.minutesLate ? `${record.minutesLate} min` : '—'}</td><td>${statusBadge(record.status)}</td></tr>`;
    }).join('');
    $('#student-attendance-empty').classList.toggle('show', data.attendance.length === 0);
    const todayRecord = data.attendance.find((record) => record.date === todayKey);
    $('#student-clock-in').disabled = assistant.status !== 'Active' || Boolean(todayRecord?.timeIn);
    $('#student-clock-out').disabled = assistant.status !== 'Active' || !todayRecord?.timeIn || Boolean(todayRecord?.timeOut);
  }

  // Loads the dashboard through the role-aware dashboard endpoint.
  async function loadWorkspace() {
    const result = await request('dashboard');
    if (result.data.role === 'student_assistant') {
      const [scheduleResult, attendanceResult] = await Promise.all([
        request('schedules'),
        request('attendance'),
      ]);
      renderStudentWorkspace({
        assistant: result.data.assistant,
        schedules: scheduleResult.data,
        attendance: attendanceResult.data,
      });
      return;
    }
    const [assistantResult, scheduleResult, attendanceResult] = await Promise.all([
      request('assistants'),
      request('schedules'),
      request('attendance'),
    ]);
    state.assistants = assistantResult.data;
    state.schedules = scheduleResult.data;
    state.attendance = attendanceResult.data;
    $('#auth-screen').hidden = true;
    $('#student-shell').hidden = true;
    $('#app-shell').hidden = false;
    $('.profile-copy strong').textContent = currentUser.username;
    $('.profile-copy small').textContent = currentUser.role;
    $('.avatar').textContent = currentUser.username.slice(0, 2).toUpperCase();
    $('.top-avatar').textContent = currentUser.username.slice(0, 2).toUpperCase();
    renderAll();
    await refreshReport();
  }

  // Shows either the initial administrator setup form or the login form.
  function showAuth(needsSetup) {
    $('#app-shell').hidden = true;
    $('#student-shell').hidden = true;
    $('#auth-screen').hidden = false;
    $('#auth-title').textContent = needsSetup ? 'Set up your admin account' : 'Sign in';
    $('#auth-copy').textContent = needsSetup
      ? 'Create the first administrator for this attendance system.'
      : 'Enter your username and password to continue.';
    $('#auth-eyebrow').textContent = needsSetup ? 'FIRST-TIME SETUP' : 'ACCOUNT ACCESS';
    if (needsSetup) {
      authMode = 'setup';
    } else if (authMode === 'setup') {
      authMode = 'login';
    }
    const isRegistering = authMode === 'register' && !needsSetup;
    const creatingAdmin = authMode === 'setup';
    $('#auth-screen').classList.toggle('is-registering', isRegistering);
    $('#password-requirement').hidden = true;
    $('#register-fields').hidden = !isRegistering;
    $('#register-fields').querySelectorAll('input').forEach((input) => {
      input.required = isRegistering;
    });
    $('#auth-title').textContent = creatingAdmin ? 'Set up your admin account' : isRegistering ? 'Create a student account' : 'Sign in';
    $('#auth-copy').textContent = creatingAdmin
      ? 'Create the first administrator for this attendance system.'
      : isRegistering
        ? 'Create an account to access your student assistant DTR.'
        : 'Enter your username and password to continue.';
    $('#auth-submit').innerHTML = `${creatingAdmin ? 'Create admin account' : isRegistering ? 'Register' : 'Sign in'} ${icon('chevron')}`;
    $('#auth-hint').textContent = isRegistering
      ? 'An administrator will add your student details and activate your account.'
      : creatingAdmin
        ? 'Use a password with at least 10 characters.'
        : 'Sign in with your registered username and password.';
    $('#auth-hint').hidden = !isRegistering && !creatingAdmin;
    $('#auth-confirm-wrap').hidden = !(creatingAdmin || isRegistering);
    $('#auth-confirm').required = creatingAdmin || isRegistering;
    $('#auth-confirm').disabled = !(creatingAdmin || isRegistering);
    $('#auth-password').setAttribute('minlength', creatingAdmin || isRegistering ? '10' : '1');
    $('#auth-password').autocomplete = creatingAdmin || isRegistering ? 'new-password' : 'current-password';
    $('#auth-switch').hidden = creatingAdmin;
    $('#auth-switch').textContent = isRegistering
      ? 'Already have an account? Log in'
      : 'New here? Create an account';
    $('#auth-error').textContent = '';
    $('#auth-form').onsubmit = async (event) => {
      event.preventDefault();
      $('#auth-error').textContent = '';
      const username = $('#auth-username').value.trim();
      const password = $('#auth-password').value;
      const requiredSelectors = ['#auth-username', '#auth-password'];
      if (isRegistering) {
        requiredSelectors.unshift('#auth-full-name');
      }
      if (creatingAdmin || isRegistering) {
        requiredSelectors.push('#auth-confirm');
      }
      const missingField = requiredSelectors.find((selector) => {
        const value = $(selector).value;
        return selector === '#auth-password' || selector === '#auth-confirm'
          ? value.length === 0
          : value.trim() === '';
      });
      if (missingField) {
        $('#auth-error').textContent = 'Complete all required fields.';
        $(missingField).focus();
        return;
      }
      if ((creatingAdmin || isRegistering) && password.length < 10) {
        $('#auth-error').textContent = 'Use a password with at least 10 characters.';
        $('#auth-password').focus();
        return;
      }
      if ((creatingAdmin || isRegistering) && password !== $('#auth-confirm').value) {
        $('#auth-error').textContent = 'The passwords do not match.';
        return;
      }
      try {
        const values = Object.fromEntries(new FormData($('#auth-form')).entries());
        const result = await request(creatingAdmin ? 'setup' : isRegistering ? 'register' : 'login', {
          method: 'POST',
          body: { ...values, username, password },
        });
        currentUser = result.user;
        authMode = 'login';
        await loadWorkspace();
      } catch (error) {
        $('#auth-error').textContent = error.message;
      }
    };
  }

  // Creates one labeled form field for a modal.
  function inputField(label, name, type, value = '', required = true, attributes = '') {
    return `<div class="field"><label for="f-${name}">${label}</label><input id="f-${name}" name="${name}" type="${type}" value="${escapeHtml(value)}" ${required ? 'required' : ''} ${attributes}></div>`;
  }

  // Creates one select field for a modal.
  function selectField(label, name, options, selectedValue) {
    const optionHtml = options.map((option) => `
      <option value="${escapeHtml(option.value)}" ${String(option.value) === String(selectedValue) ? 'selected' : ''}>${escapeHtml(option.label)}</option>`).join('');
    return `<div class="field"><label for="f-${name}">${label}</label><select id="f-${name}" name="${name}" required>${optionHtml}</select></div>`;
  }

  // Opens an assistant, schedule, or attendance edit form.
  function openModal(type, item = null) {
    editing = item ? item.id : null;
    backdrop.dataset.type = type;
    let fields = '';
    if (type === 'assistant') {
      $('#modal-eyebrow').textContent = 'TEAM MANAGEMENT';
      $('#modal-title').textContent = item ? 'Edit assistant' : 'Add assistant';
      fields = `<div class="form-grid">
        ${inputField('Student number', 'id', 'text', item?.id || '', true, 'maxlength="20" pattern="[A-Za-z0-9-]{3,20}"')}
        ${selectField('Status', 'status', ['Active', 'Inactive'].map((value) => ({ value, label: value })), item?.status || 'Active')}
        ${inputField('First name', 'first', 'text', item?.first || '', true, 'maxlength="50"')}
        ${inputField('Last name', 'last', 'text', item?.last || '', true, 'maxlength="50"')}
        ${inputField('Course', 'course', 'text', item?.course || '', true, 'maxlength="50"')}
        ${inputField('Year level', 'year', 'number', item?.year || 1, true, 'min="1" max="8"')}
        ${inputField('Contact number (optional)', 'contact', 'tel', item?.contact || '', false, 'maxlength="20"')}
        ${item ? '' : `<div class="form-section-label">Optional student login</div>${inputField('Login username', 'loginUsername', 'text', '', false, 'minlength="3" maxlength="50" autocomplete="off"')}${inputField('Temporary password', 'loginPassword', 'password', '', false, 'minlength="10" autocomplete="new-password"')}`}
      </div>`;
    }
    if (type === 'schedule') {
      $('#modal-eyebrow').textContent = 'WEEKLY ROSTER';
      $('#modal-title').textContent = item ? 'Edit schedule' : 'Add schedule';
      const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
      fields = `<div class="form-grid">
        ${selectField('Student assistant', 'assistantId', state.assistants.map((assistant) => ({ value: assistant.id, label: `${assistantName(assistant)} · ${assistant.id}` })), item?.assistantId || state.assistants.find((assistant) => assistant.status === 'Active')?.id)}
        ${selectField('Day of week', 'day', days.map((value) => ({ value, label: value })), item?.day || 'Mon')}
        ${inputField('Time in', 'in', 'time', item?.in || '09:00')}
        ${inputField('Time out', 'out', 'time', item?.out || '13:00')}
      </div>`;
    }
    if (type === 'attendance') {
      $('#modal-eyebrow').textContent = 'DAILY TIME RECORD';
      $('#modal-title').textContent = item ? 'Edit attendance' : 'Record attendance';
      const assistants = state.assistants.filter((assistant) => assistant.status === 'Active');
      const selectedAssistant = item?.assistantId || assistants[0]?.id;
      const selectedDate = item?.date || todayKey;
      const weekday = dayNames[new Date(`${selectedDate}T12:00:00`).getDay()];
      const shifts = state.schedules.filter((schedule) => schedule.assistantId === selectedAssistant && schedule.day === weekday);
      fields = `<div class="form-grid">
        ${selectField('Student assistant', 'assistantId', assistants.map((assistant) => ({ value: assistant.id, label: `${assistantName(assistant)} · ${assistant.id}` })), selectedAssistant)}
        ${inputField('Date', 'date', 'date', selectedDate)}
        ${inputField('Time in', 'timeIn', 'time', item?.timeIn || '', false)}
        ${inputField('Time out', 'timeOut', 'time', item?.timeOut || '', false)}
        ${selectField('Attendance', 'status', [
          { value: 'Auto', label: 'Automatic status' },
          { value: 'Absent', label: 'Absent' },
        ], item?.status === 'Absent' ? 'Absent' : 'Auto')}
      </div><div class="field-hint">Status and minutes late are calculated from the assigned shift when saved.</div>`;
      if (!shifts.length && !item) {
        fields += '<div class="inline-validation">No shift is scheduled for this assistant on the selected date.</div>';
      }
    }
    const deleteButton = item ? '<button class="button button-secondary" type="button" id="delete-item">Delete</button>' : '';
    form.innerHTML = `${fields}<div class="inline-validation" id="modal-error" role="alert"></div><div class="form-actions">${deleteButton}<button class="button button-secondary" type="button" id="cancel-modal">Cancel</button><button class="button button-primary" type="submit">${item ? 'Save changes' : 'Save record'}</button></div>`;
    backdrop.classList.add('open');
    $('#cancel-modal').addEventListener('click', closeModal);
    $('#delete-item')?.addEventListener('click', deleteItem);
    form.onsubmit = submitModal;
  }

  // Closes the open editor modal and clears its submit handler.
  function closeModal() {
    backdrop.classList.remove('open');
    form.onsubmit = null;
  }

  // Saves the current modal record through its matching API action.
  async function submitModal(event) {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(form).entries());
    const type = backdrop.dataset.type;
    const submitButton = form.querySelector('[type="submit"]');
    submitButton.disabled = true;
    $('#modal-error').textContent = '';
    try {
      if (type === 'assistant') {
        values.year = Number(values.year);
        await request('saveAssistant', {
          method: 'POST',
          body: {
            assistant: values,
            oldStudentNo: editing ? String(editing) : null,
          },
        });
        if (editing && String(editing) !== String(values.id)) {
          await Promise.all([refreshAssistants(), refreshSchedules(), refreshAttendance()]);
        } else {
          await refreshAssistants();
        }
      }
      if (type === 'schedule') {
        await request('saveSchedule', {
          method: 'POST',
          body: { schedule: values, id: editing },
        });
        await refreshSchedules();
      }
      if (type === 'attendance') {
        await request('saveAttendance', {
          method: 'POST',
          body: { attendance: values, id: editing },
        });
        await refreshAttendance();
      }
      closeModal();
      showToast(editing ? 'Changes saved.' : 'Record added.');
    } catch (error) {
      $('#modal-error').textContent = error.message;
      showToast(error.message);
    } finally {
      if (submitButton.isConnected) {
        submitButton.disabled = false;
      }
    }
  }

  // Confirms and deletes the record currently being edited.
  async function deleteItem() {
    if (!window.confirm('Delete this record? This cannot be undone.')) {
      return;
    }
    const type = backdrop.dataset.type;
    const actionByType = {
      assistant: 'deleteAssistant',
      schedule: 'deleteSchedule',
      attendance: 'deleteAttendance',
    };
    const bodyByType = {
      assistant: { studentNo: String(editing) },
      schedule: { id: editing },
      attendance: { id: editing },
    };
    try {
      await request(actionByType[type], { method: 'POST', body: bodyByType[type] });
      if (type === 'assistant') {
        await Promise.all([refreshAssistants(), refreshSchedules(), refreshAttendance()]);
      } else if (type === 'schedule') {
        await Promise.all([refreshSchedules(), refreshAttendance()]);
      } else {
        await refreshAttendance();
      }
      closeModal();
      showToast('Record deleted.');
    } catch (error) {
      showToast(error.message);
    }
  }

  // Downloads the current server-filtered report as a CSV file.
  function exportReport() {
    const records = state.report?.records || [];
    const headings = ['Student number', 'Assistant', 'Date', 'Schedule', 'Time in', 'Time out', 'Minutes late', 'Status'];
    const rows = records.map((record) => {
      const assistant = findAssistant(record.assistantId);
      const schedule = findSchedule(record.scheduleId);
      return [
        record.assistantId,
        assistantName(assistant),
        record.date,
        schedule ? `${schedule.day} ${schedule.in}-${schedule.out}` : '',
        record.timeIn || '',
        record.timeOut || '',
        record.minutesLate,
        record.status,
      ];
    });
    const csv = [headings, ...rows].map((row) => row
      .map((value) => `"${String(value ?? '').replace(/"/g, '""')}"`)
      .join(',')).join('\r\n');
    const blob = new Blob(['\ufeff', csv], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `shiftline-report-${$('#report-from').value || 'all'}-to-${$('#report-to').value || todayKey}.csv`;
    link.click();
    URL.revokeObjectURL(url);
  }

  // Requests a server-recorded time in for the signed-in student assistant.
  async function clockIn() {
    try {
      await request('clockIn', { method: 'POST' });
      const result = await request('attendance');
      studentData.attendance = result.data;
      renderStudentWorkspace(studentData);
      showToast('Time in recorded.');
    } catch (error) {
      showToast(error.message);
    }
  }

  // Requests a server-recorded time out for the signed-in student assistant.
  async function clockOut() {
    try {
      await request('clockOut', { method: 'POST' });
      const result = await request('attendance');
      studentData.attendance = result.data;
      renderStudentWorkspace(studentData);
      showToast('Time out recorded.');
    } catch (error) {
      showToast(error.message);
    }
  }

  // Signs out the current user and returns to the login page.
  async function logout() {
    try {
      await request('logout', { method: 'POST' });
      currentUser = null;
      const bootstrap = await request('bootstrap');
      csrf = bootstrap.csrf;
      showAuth(false);
    } catch (error) {
      showToast(error.message);
    }
  }

  // Connects page controls to their matching presentation actions.
  function bindEvents() {
    $$('[data-view]').forEach((button) => button.addEventListener('click', () => showView(button.dataset.view)));
    $$('[data-nav]').forEach((button) => button.addEventListener('click', () => showView(button.dataset.nav)));
    $$('[data-modal]').forEach((button) => button.addEventListener('click', () => openModal(button.dataset.modal)));
    $$('[data-action="clock"]').forEach((button) => button.addEventListener('click', () => openModal('attendance')));
    $('#menu-toggle').addEventListener('click', () => $('#sidebar').classList.toggle('open'));
    $('#logout').addEventListener('click', logout);
    $('#student-logout').addEventListener('click', logout);
    $('#student-clock-in').addEventListener('click', clockIn);
    $('#student-clock-out').addEventListener('click', clockOut);
    $('#auth-switch').addEventListener('click', () => {
      authMode = authMode === 'register' ? 'login' : 'register';
      $('#auth-form').reset();
      showAuth(false);
    });
    $('#auth-password').addEventListener('focus', () => {
      $('#password-requirement').hidden = authMode !== 'register';
    });
    $('#auth-password').addEventListener('input', () => {
      const hint = $('#password-requirement');
      if (authMode === 'register' && document.activeElement === $('#auth-password')) {
        hint.hidden = false;
        hint.textContent = $('#auth-password').value.length >= 10
          ? 'Password meets the 10-character minimum.'
          : 'Use at least 10 characters.';
      }
    });
    $('#auth-password').addEventListener('blur', () => {
      $('#password-requirement').hidden = true;
    });
    ['attendance-search', 'attendance-date', 'attendance-filter'].forEach((id) => {
      $(`#${id}`).addEventListener('input', renderAttendance);
    });
    ['assistant-search', 'assistant-filter'].forEach((id) => {
      $(`#${id}`).addEventListener('input', renderAssistants);
    });
    ['schedule-search', 'schedule-day'].forEach((id) => {
      $(`#${id}`).addEventListener('input', renderSchedules);
    });
    $('#apply-report').addEventListener('click', () => refreshReport().catch((error) => showToast(error.message)));
    $('#export-csv').addEventListener('click', exportReport);
    $('#print-report').addEventListener('click', () => window.print());
    $('#modal-close').addEventListener('click', closeModal);
    backdrop.addEventListener('click', (event) => {
      if (event.target === backdrop) {
        closeModal();
      }
    });
    document.body.addEventListener('click', (event) => {
      const assistantButton = event.target.closest('[data-edit-assistant]');
      const scheduleButton = event.target.closest('[data-edit-schedule]');
      const attendanceButton = event.target.closest('[data-edit-att]');
      if (assistantButton) {
        openModal('assistant', findAssistant(assistantButton.dataset.editAssistant));
      } else if (scheduleButton) {
        openModal('schedule', findSchedule(scheduleButton.dataset.editSchedule));
      } else if (attendanceButton) {
        const record = state.attendance.find((item) => String(item.id) === attendanceButton.dataset.editAtt);
        openModal('attendance', record);
      }
    });
  }

  // Starts the application using the server's session and setup state.
  async function start() {
    bindEvents();
    const now = new Date();
    $('#today-label').textContent = now.toLocaleDateString('en-US', { weekday: 'short', month: 'short', day: 'numeric' });
    $('#attendance-date').value = todayKey;
    $('#report-to').value = todayKey;
    const weekStart = new Date(today);
    weekStart.setDate(weekStart.getDate() - 6);
    $('#report-from').value = toDateKey(weekStart);
    try {
      const bootstrap = await request('bootstrap');
      csrf = bootstrap.csrf;
      if (bootstrap.authenticated) {
        currentUser = bootstrap.user;
        await loadWorkspace();
      } else {
        showAuth(bootstrap.needsSetup);
      }
    } catch (error) {
      showAuth(false);
      $('#auth-error').textContent = error.message.includes('API response')
        ? error.message
        : `${error.message} Start Apache and MySQL/MariaDB, then import database.sql if this is the first run.`;
    }
  }

  // Refreshes only the currently displayed attendance list in the background.
  async function refreshInBackground() {
    if (!currentUser || document.hidden) {
      return;
    }
    try {
      if (currentUser.role === 'student_assistant') {
        await loadWorkspace();
      } else {
        await refreshAttendance();
      }
    } catch (error) {
      if (error.message.includes('sign in')) {
        currentUser = null;
        showAuth(false);
      }
    }
  }

  installIcons();
  start();
  window.setInterval(refreshInBackground, 60000);
})();
