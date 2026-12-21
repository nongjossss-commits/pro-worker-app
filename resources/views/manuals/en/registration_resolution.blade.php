{{-- User Manual: Registration Resolution (English) --}}

<h4><i class="bi bi-file-earmark-text-fill me-2"></i>What is this menu?</h4>
<p>
    The <strong>"Registration Resolution"</strong> menu is used to manage
    <strong>cabinet resolutions</strong> regarding periodic new registration rounds for migrant workers issued by the government.
    The system stores the forms, timelines, and employees entering that resolution
</p>

<h4><i class="bi bi-person-check me-2"></i>Who can access this menu?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> <span class="manual-role">Staff</span> — full access</li>
    <li><span class="manual-role">Caretaker</span> — can do day-to-day work (employee data, appointments) but cannot change workflow structure or finance data; ticks steps only when granted the "update progress steps" permission</li>
    <li><span class="manual-role">Employer</span> (customer account) — cannot open this menu</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>What the page looks like</h4>
<ol>
    <li><strong>Resolution tabs</strong> — each tab is 1 cabinet resolution (e.g. Nov 2023 Resolution, Mar 2024 Resolution)</li>
    <li><strong>Search box</strong> — type part of an employer or employee name and matching suggestions appear instantly (no need to type the full name); click a suggestion to filter the list right away · searches name (Thai / English), passport no., work permit no., ID no., RA no., pink card no. and <strong>request no.</strong> — including the request no. on Workflow / Pre-Production work cards and on registration / renewal resolution cards · the suggestions shown while typing use the same rules as pressing Search</li>
    <li><strong>Two search boxes</strong> — box 1 takes an employee (name / passport / any number), an employer or a job owner; pick from the list: an employee = only that person, an employer = only that employer, a job owner = every employer under them (typing and pressing Enter searches the typed text) · box 2 opens once box 1 has a value and narrows box 1's result further, with the same kinds of text · inside an employer card, a term that matches the employer / job owner shows all of its employees; a term that matches an employee shows only the matching ones</li>
    <li><strong>Employer cards</strong> — shows employers who have employees in this resolution</li>
    <li><strong>Status filter</strong> — filter by step (pending, in progress, done)</li>
    <li><strong>Progress filter</strong> — filter by visa-only / both / renewal</li>
    <li><strong>Back to the same spot after a "Manage selected" tool:</strong> e.g. Automated PDF, Advanced Edit — when done (or cancelled) you land back on the same page with the employer cards you had open opened again, scrolled back to where you were (the page and the list inside the card), and your selection still ticked, ready to carry on · opening the menu normally still starts at the top</li>
    <li><strong>"Expenses" button on employee cards:</strong> record the work's costs (e.g. change of employer fee, insurance) with the payee's QR / account and proof-of-work files — any number of times until the card is finished · the "Manage selected" bar has "Record expenses (one shared payment channel)" (several people, one QR) and "Create expense claim" (accounting) — details in the Finance manual, section 13</li>
    <li><strong>Expense status on the card:</strong> the "Expenses" button counts each status — <span class="badge bg-warning text-dark">2</span> not claimed yet · <span class="badge bg-info text-dark">1</span> on a claim, not paid yet · <span class="badge bg-success">✓1</span> paid (point at it for the amounts) · yellow while something is not claimed, green outline when all paid · more filters: <strong>Not claimed yet / On a claim, not paid yet / Partly paid / All paid</strong> (one paid + one not claimed counts in "Not claimed yet" and "Partly paid") · the expense window: totals per status, a "All paid" / "Partly paid" line, a clear status on every expense, the claim number opens it in Finance (the whole claim, other people's expenses too), approved / paid expenses show who approved, when and who paid, the account and the proof of payment (slip / receipt) to click and view — while the Finance menu is not unlocked with its password, a link to the claim instead</li>
    <li><strong>Shortcut to Expense Claims / deleting expenses (2026-12-04):</strong> in a card's "Expenses" popup, an expense not claimed yet has <strong>"Go to Expense Claims"</strong> (a group expense: <strong>"Group on Expense Claims"</strong>) — it opens the Expense Claims page showing just that expense / the whole group, already ticked and ready to claim · or tick several employees → "Manage selected" → <strong>"Open on the Expense Claims page"</strong> (people with nothing waiting are named) · a group expense has <strong>"Remove from group"</strong> (deletes that person's expense in the group — nothing stays waiting to be claimed) and the group window has <strong>"Delete the whole group"</strong> · expenses already on a claim cannot be deleted (remove them from the claim first) · the popup header has <strong>"Go to the job card"</strong> to come back to this card from any page</li>
    <li><strong>"Work expenses" filter:</strong> above the employer list — all / recorded / not recorded yet (with counts) — filters the employee cards of the employer cards that are open, to see who has no expense recorded yet</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>How to use it</h4>

<h5>1. Select the resolution you want</h5>
<div class="manual-step">
    Click that resolution's tab → shows every employer + employee in that resolution
</div>

<h5>2. Register an employee into the resolution</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Open the employer's card</li>
        <li>Click "Add Employee to Resolution"</li>
        <li>Select the employees to include in this resolution</li>
        <li>Click "Confirm"</li>
    </ol>
</div>

<h5>3. Track each employee's status</h5>
<div class="manual-step">
    Employee cards show:
    <ul class="mb-0">
        <li>Light blue = visa only (only doing visa)</li>
        <li>Dark blue = both (doing visa + work permit)</li>
        <li>Solid border = the highest step completed so far</li>
    </ul>
</div>

<h5>4. Filter with multiple criteria</h5>
<div class="manual-step">
    Hold Ctrl/Cmd to select several statuses at once — filter by multiple progress states in one go
</div>

<h5>5. Auto Settings — per-tab configuration</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Open the resolution tab you want → click <strong>"Auto Settings"</strong></li>
        <li>The popup header shows the <strong>tab name</strong> + a note that it only applies to this tab</li>
        <li>Fill in the Auto WP/Visa Expiry + MOU Group → Save</li>
        <li>Each tab has its own independent Auto Settings, with no overlap</li>
        <li><strong>Only updates the new expiry dates after Finish</strong> — it never pulls employees into the menu (the popup says so too)</li>
    </ol>
</div>

<h5>6. Employees enter this menu only when added by hand — no automatic pull-in</h5>
<div class="manual-step">
    Registration Resolution registers new employees: an employee enters this menu <strong>only through "Add employee" in this menu</strong> — the system <strong>does not pull</strong> anyone in by expiry date (automatic pull-in stopped on 04/08/2026)
    <br>
    <strong>Auto Settings</strong> (section 5) only <strong>update the new expiry dates</strong> of employees in this tab 24 hours after they are marked completed — they have nothing to do with pulling employees in
    <br>
    Only Finish / Cancel removes an employee from the menu · the colour follows progress (none / visa_only / work_permit_only / both)
    <br>
    <strong>Cancel also hides the employee from the Employees menu and the employer page</strong> — if you cancelled someone the office did not register (e.g. registered elsewhere, moved to one of our employers, and pulled into this menu before 04/08/2026), a Super Admin (or an Admin granted the permission) opens <strong>"Employees cancelled in Registration Resolution"</strong> and presses <strong>"Return to the Employees menu"</strong> — the page covers every tab, grouped by employer, and shows where each person came from (added in Registration Resolution / came from elsewhere / unknown) · each employee is shown as <strong>the same card as in the Employees menu</strong> (photo and the same buttons), with the tick box in the card's top-right corner; the strip under the card shows the origin, the tab, when/who cancelled, and a return button for that person · they become ordinary employees again; nothing else changes and a Renewal Resolution listing stays · the locate-employer button explains why a cancelled employee is not in the employer's list
</div>

<h5>7. Selecting completed employees and 3-way Select All</h5>
<div class="manual-step">
    A completed employee's checkbox is hidden during the 24-hour Undo window; after it the employee moves into the history — click the <strong>Saved to Database</strong> box to list and select everyone finished. Select All on an employer with both completed and not-completed employees asks: <strong>All / Completed only / Not completed only</strong> (for export, bulk edit, download).
</div>

<h5>8. Teams</h5>
<div class="manual-step">
    <strong>Manage Team</strong> on the employee card → pick or create a team (e.g. "Batch 1"). Teams are separate per resolution tab and per employer; rename/delete updates instantly without reloading.
    <br><strong>Finished employees keep their team:</strong> renaming / deleting a team or changing someone's team only affects employees not finished yet — finished ones stay in their old team and can be found by that name in the history.
    <br><strong>History (clock button on the employer card):</strong> a finished employee stays in the list for 24 hours, then moves into that employer's <strong>Completed Work History</strong> popup. View one month at a time (opens on "All months", newest first — 21/12/2026: <strong>a team stays together</strong> even when its people were finished on different days, weeks or months · the team heading shows the finish date range · each card shows its finish date underneath · people with no team are grouped by finish day · teams are ordered by their most recent finish · about the 400 most recent people are shown; use the month / date filters or search for older ones) or a date range; search employees (name / passport / request no. / RA no.) and teams — typing a search looks in every month. People finished before dates were kept are under "No date (older records)". To select finished people for export / download, click the <strong>Saved to Database</strong> box, which still lists everyone finished. · <strong>Step numbers / "Cancelled" on the scoreboard:</strong> count only people still in the list (not those already moved into history) · clicking a number shows only employer cards that list someone matching it — no empty cards.
    <br><strong>"Completed Work History" popup:</strong> opens almost full screen and shows people as the same cards as the Employees menu (no steps), grouped by team · tick cards in the popup and the selection bar appears at the bottom centre, working the same as for the normal employee list (Download Files / Advanced Export / Advanced Edit / View Selected) · "Select All" ticks every card in the popup · a card with a <strong>red "Notified out"</strong> or <strong>yellow "Now with another employer"</strong> badge is someone no longer with this employer — check whether to include them before summarising or downloading
</div>

<h5>9. Appointments and request numbers per tab</h5>
<div class="manual-step">
    Appointment date/place and request number are stored <strong>per resolution tab</strong> — setting them in one tab never shows up in another tab or menu.
    <br><strong>Cross-date appointment search:</strong> the "Dashboard & Appointments" page for this tab has a search box next to the calendar. Type an employer name/ID, employee name, passport, or RA no. (2+ characters) and it searches <strong>every date in this tab</strong> with a matching appointment, showing results grouped by date right away (scoped to this tab only — use the top-bar Appointment Calendar instead to search across every menu). Clear the box to go back to the selected day.
    <br><strong>Click a date to filter first (two layers):</strong> clicking a date on the calendar selects it as the first filter layer — if you then type a search, it searches <strong>only within that date</strong>. Clicking that same date again clears the selection, back to "no date selected" (if a search is active, it switches straight back to searching every date in this tab). With no date selected, search behaves exactly as before, across every date.
    <br><strong>The appointments list no longer pushes the page down:</strong> the results panel (below the calendar) has a fixed height — with many appointment cards it scrolls <strong>within that panel</strong> instead, the same way other list panels in this program work.
</div>

<h5>10. Tab badge switch (Super Admin)</h5>
<div class="manual-step">
    Next to the tab edit button — for a tab prepared in advance but not live yet: employees still work normally but the "in resolution group…" card badge and notification badge are hidden, so it doesn't clash with the current round.
</div>

<h5>11. Move attachment files for many employees (Super Admin)</h5>
<div class="manual-step">
    Tick employees → <strong>Move Attachment Files</strong> → swap / move & delete source / <strong>merge into B</strong> (combines both PDFs). Selected employees only; can be delegated to specific Admin/Staff.
</div>

<h5>12. Deleting a tab that already has bills</h5>
<div class="manual-step">
    Deleting a tab hides it for 7 days (restorable), then deletes it permanently. Jobs <strong>with bills</strong> are never deleted — bills and payment history stay and can still be collected or credited in Finance (red "tab deleted" badge).
</div>

<h4><i class="bi bi-lightbulb me-2"></i>Tips</h4>

<div class="manual-tip">
    <strong>Progress badge colors:</strong> the system uses 4 color levels so you can quickly see which step each employee is on
</div>

<div class="manual-tip">
    <strong>The status filter shows only matches:</strong> if you filter "Visa only", you'll only see employers with employees doing visa only
</div>
<div class="manual-tip">
    <strong>Send to a LINE chat:</strong> drag the <i class="bi bi-grid-3x2-gap-fill"></i> button on a card into the chat, or click it to copy text / a card image / share — see the Employees manual, section 11
</div>
<div class="manual-tip">
    <strong>Operator (<i class="bi bi-person-badge-fill"></i> button, bottom-right of the card):</strong> pick a user, or "Outside person (type a name)" and type any name, or "None" to clear — the same in Registration, Renewal (every tab), Pre-Production and Workflow · typed names show "(outside)" · choosing an operator never changes the card's status
</div>

<h4><i class="bi bi-question-circle me-2"></i>Frequently Asked Questions</h4>
<dl>
    <dt>Q: Can I add a new resolution?</dt>
    <dd>A: Yes — Super Admin can add one via the Resolution Tabs Settings menu</dd>

    <dt>Q: Can one employee be in multiple resolutions?</dt>
    <dd>A: Yes — one employee can be part of several resolutions, and will appear on the card of every resolution they're in</dd>

    <dt>Q: Why did an employer's card disappear?</dt>
    <dd>A: If that employer has no employees within the current filter scope, their card won't be shown</dd>
</dl>

<div class="manual-tip">
    <strong>Details on the employee card:</strong> under the name the card shows up to 6 details — the same set as the Employees menu cards (Super Admin picks and orders them under Super Admin Settings → "Employee Card Details") · nationality always shows · each detail has a <strong>copy button</strong> <i class="bi bi-copy"></i> — one click copies it, no text selecting · editing the employee updates the card right away
</div>

<div class="manual-tip">
    <strong>Job card colours:</strong> the left bar and the glow follow the renewal progress — dark blue = both renewed (ready to finish), purple = visa renewed, amber = work permit renewed, green = finished, grey = cancelled (the card background stays as before) · hovering lifts the card with a coloured shadow
</div>
