{{-- User Manual: Notifications (English) --}}

<h4><i class="bi bi-bell-fill me-2"></i>What is this menu?</h4>
<p>
    The <strong>"Notifications"</strong> menu holds all the alerts the system generates automatically —
    e.g. passports nearing expiry, visas nearing expiry, jobs approaching their deadline, new messages from employers
</p>
<div class="alert alert-info small">
    <strong>Notified-out employees (21/12/2026):</strong> employees in "Notified-Out Employees" who have not been notified in to a new employer <strong>get no alerts at all</strong> (90-day report, passport, visa, work permit, insurance, etc.) — not in this menu, the bell count, the after-login popup, the mobile app or the daily report · once they leave that status (notified in to a new employer, restored, or moved to a new employer) their alerts come back by themselves straight away; alerts you cancelled stay cancelled
</div>

<h4><i class="bi bi-person-check me-2"></i>Who can access it?</h4>
<p>Anyone with the <code>view-notifications</code> permission</p>

<h4><i class="bi bi-list-check me-2"></i>How to use it</h4>

<h5>1. View notifications</h5>
<div class="manual-step">
    Click the bell icon on the navbar, or open the Notifications menu — items are shown newest first · the "card" view shows tiles like the Employees menu (filling each row edge to edge, number top-left, tick box top-right, flag/nationality beside the photo) — the card colour still shows urgency (red ≤ 30 days, yellow ≤ 60 days, grey = already expired) · the due date, days left and the buttons are at the bottom of the tile · the "table" view is unchanged · <strong>Filter by month</strong>: pick a month and year (e.g. December 2026) → each tab lists <strong>everyone whose document for that tab expires in that month</strong>, including people not alerted yet (alerts are only created inside each type's "days before expiry" window, e.g. 30 days for visas) — those show a "Not alerted yet" label and only the edit / locate buttons (renew and cancel become available once the alert exists)
</div>

<h5>2. Mark as read</h5>
<div class="manual-step">
    Click a notification → the system marks it as read automatically
</div>

<h5>3. Dismiss/delete a notification</h5>
<div class="manual-step">
    Click the X icon on a notification — available to everyone who can open this menu · after you confirm, <strong>the page does not reload</strong> — the item slides out of its tab to the top of "Cancelled Items" (with Restore / Delete permanently) and the tab counts update at once, so you can go straight on to the next one
    <br>
    <strong>Cancel several at once:</strong> tick employees in the open tab → bottom bar "Actions" → <strong>"Cancel notifications of the selected"</strong> → confirm · only the open tab's notifications are cancelled (the selection is remembered across tabs / menus — employees without a notification in this tab are skipped) · not offered on "Cancelled Items" and "Employer documents"
    <br>
    <strong>Cancelled items do not come back by themselves:</strong> the daily expiry check, saving the notification settings (number of days / on-off) or editing the employee leave them in "Cancelled Items", and they are <strong>not counted</strong> in the Notifications menu number · a new notification appears only when <strong>the document's expiry date changes</strong> (e.g. renewed and nearing expiry again) — once the document changes or is filled in, the old cancelled item is cleared · items more than 1 year past due are cleared as before
</div>

<h5>4. Snooze a notification</h5>
<div class="manual-step">
    Some notifications can be snoozed (e.g. pushing back a visa-expiry reminder) — click the "Snooze" button
</div>

<h5>5. Edit the employee</h5>
<div class="manual-step">
    Click <i class="bi bi-pencil-fill"></i> (Edit Employee) on an employee card or row — the edit form opens in a window on the same page; after saving, the notification list refreshes with the latest data. (Shown while the "Employees" menu is enabled; if that menu has a password, you are asked for it first.)
</div>

<h4><i class="bi bi-lightbulb me-2"></i>Tips</h4>

<div class="manual-tip">
    <strong>Search box:</strong> type part of an employee or employer name and matching suggestions appear instantly (no need to type the full name); click a suggestion to filter the list right away — only searches within the currently open tab
    <br><strong>Two search boxes</strong> — box 1 takes an employee (name / passport / any number), an employer or a job owner; pick from the list: an employee = only that person, an employer = only that employer, a job owner = every employer under them (typing and pressing Enter searches the typed text) · box 2 opens once box 1 has a value and narrows box 1's result further, with the same kinds of text
</div>

<div class="manual-tip">
    <strong>Web Push:</strong> enable notification permissions in your browser to receive real-time alerts
</div>

<div class="manual-tip">
    <strong>Expiry Scanner:</strong> the system scans expiry dates every morning (the CheckExpiries cron job) — new notifications are created automatically
</div>
<div class="manual-tip">
    <strong>Send to a LINE chat:</strong> drag the <i class="bi bi-grid-3x2-gap-fill"></i> button on a card into the chat, or click it to copy text / a card image / share — see the Employees manual, section 11
</div>

<div class="manual-tip">
    <strong>Items per page:</strong> the <strong>25 / 50 / 100</strong> buttons on the filter bar, the same as the Employees menu — your last choice is remembered in this browser (default 25)
</div>

<div class="manual-tip">
    <strong>Selection and your place:</strong> ticked employees are remembered when you change page (page 1 → 2), switch tabs or refresh — the bar counts every page, and download / export / edit use the whole selection until you press <strong>Clear Selection</strong> · after saving / deleting / cancelling / editing and coming back, or a refresh, the page returns to the card you were working on (open job cards are reopened) · moving an employee to the trash removes the card in place, without a refresh
</div>
