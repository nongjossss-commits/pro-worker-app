{{-- User Manual: Workflow (English) --}}

<h4><i class="bi bi-diagram-3-fill me-2"></i>What is this menu?</h4>
<p>
    The <strong>"Workflow"</strong> menu is the hub for jobs moving through the office's various process steps —
    e.g. filing with the Department of Employment, passport processing, visa applications, work permit issuance, etc.
    Each job moves through predefined "Steps"
</p>

<h4><i class="bi bi-person-check me-2"></i>Who can access this menu?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> <span class="manual-role">Staff</span> — can access</li>
    <li><span class="manual-role">Caretaker</span> — can do day-to-day work (employee data, appointments) but cannot change workflow structure or finance data; ticks steps only when granted the "update progress steps" permission</li>
    <li><span class="manual-role">Employer</span> (customer account) — cannot open this menu</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>What the page looks like</h4>
<ol>
    <li><strong>Step bar</strong> at the top — shows each Step a job must pass through + the number of jobs in each Step</li>
    <li><strong>Search box</strong> — type part of an employer or employee name and matching suggestions appear instantly (no need to type the full name); click a suggestion to filter the list right away · searches name (Thai / English), passport no., work permit no., ID no., RA no., pink card no. and <strong>request no.</strong> — including the request no. on Workflow / Pre-Production work cards and on registration / renewal resolution cards · the suggestions shown while typing use the same rules as pressing Search · <strong>Text cut off with "…"</strong> (e.g. a long employer name) — point at the suggestion (or move to it with the arrow keys) and a box pops up beside it with the full text, so you can be sure before picking</li>
    <li><strong>Two search boxes</strong> — box 1 takes an employee (name / passport / any number), an employer or a job owner; pick from the list: an employee = only that person, an employer = only that employer, a job owner = every employer under them (typing and pressing Enter searches the typed text) · box 2 opens once box 1 has a value and narrows box 1's result further, with the same kinds of text · inside an employer card, a term that matches the employer / job owner shows all of its employees; a term that matches an employee shows only the matching ones</li>
    <li><strong>Searching for someone finished / cancelled:</strong> normally employees finished more than 24 h ago move to History and cancelled ones are hidden — but when you <strong>search for that employee</strong> (pick the suggestion, or type the name / number and press Enter) the employer card shows them too: <strong>green</strong> with "Finished — shown because you searched for this employee" (and the date), or <strong>grey</strong> with "Cancelled — …" · searching by employer name, or not searching = unchanged</li>
    <li><strong>The "Not Started" number on the scoreboard:</strong> counts only employees <strong>not yet finished</strong> who haven't ticked the first step — finished employees are not counted (before, finished employees who never ticked a step were included, so the number was higher than the list the filter shows) · click it to filter; the list matches the number</li>
    <li><strong>Step numbers on the scoreboard:</strong> count people whose latest ticked step is that step, including people finished within the last 24 hours (green card still shown) but not those already moved into history · click a number to filter; the cards and the names inside them match the number</li>
    <li><strong>Filter bar</strong> — filter by step, employer, job type</li>
    <li><strong>Job cards</strong> — shows all jobs currently in the selected step</li>
    <li><strong>"Auto-apply MOU" button</strong> — for MOU renewal jobs the system handles automatically</li>
    <li><strong>Employer cards with nobody in progress</strong> (everyone finished / cancelled, or the <strong>employees were deleted to the trash</strong>) — greyed out, count 0, always at the bottom · cards with people in progress come first (by employer code) · deleted people are not counted and come back when restored from the trash</li>
    <li><strong>Back to the same spot after a "Manage selected" tool:</strong> e.g. Automated PDF, Advanced Edit — when done (or cancelled) you land back on the same page with the employer cards you had open opened again, scrolled back to where you were (the page and the list inside the card), and your selection still ticked, ready to carry on · opening the menu normally still starts at the top</li>
    <li><strong>"Expenses" button on employee cards:</strong> record the work's costs (e.g. change of employer fee, insurance) with the payee's QR / account and proof-of-work files — any number of times until the card is finished · the "Manage selected" bar has "Record expenses (one shared payment channel)" (several people, one QR) and "Create expense claim" (accounting) — details in the Finance manual, section 13</li>
    <li><strong>Expense status on the card:</strong> the "Expenses" button counts each status — <span class="badge bg-warning text-dark">2</span> not claimed yet · <span class="badge bg-info text-dark">1</span> on a claim, not paid yet · <span class="badge bg-success">✓1</span> paid (point at it for the amounts) · yellow while something is not claimed, green outline when all paid · more filters: <strong>Not claimed yet / On a claim, not paid yet / Partly paid / All paid</strong> (one paid + one not claimed counts in "Not claimed yet" and "Partly paid") · the expense window: totals per status, a "All paid" / "Partly paid" line, a clear status on every expense, the claim number opens it in Finance (the whole claim, other people's expenses too), approved / paid expenses show who approved, when and who paid, the account and the proof of payment (slip / receipt) to click and view — while the Finance menu is not unlocked with its password, a link to the claim instead</li>
    <li><strong>Shortcut to Expense Claims / deleting expenses (2026-12-04):</strong> in a card's "Expenses" popup, an expense not claimed yet has <strong>"Go to Expense Claims"</strong> (a group expense: <strong>"Group on Expense Claims"</strong>) — it opens the Expense Claims page showing just that expense / the whole group, already ticked and ready to claim · or tick several employees → "Manage selected" → <strong>"Open on the Expense Claims page"</strong> (people with nothing waiting are named) · a group expense has <strong>"Remove from group"</strong> (deletes that person's expense in the group — nothing stays waiting to be claimed) and the group window has <strong>"Delete the whole group"</strong> · expenses already on a claim cannot be deleted (remove them from the claim first) · the popup header has <strong>"Go to the job card"</strong> to come back to this card from any page</li>
    <li><strong>"Work expenses" filter:</strong> above the employer list — all / recorded / not recorded yet (with counts) — filters the employee cards of the employer cards that are open, to see who has no expense recorded yet</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>How to use it</h4>

<h5>1. View jobs in each step</h5>
<div class="manual-step">
    Click a Step on the step bar → shows only jobs currently in that Step
</div>

<h5>2. Move a job to the next step</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Open the job's card</li>
        <li>Click <strong>"Continue / Next Step"</strong></li>
        <li>Fill in the information the new Step requires (e.g. receipt number, date)</li>
        <li>Click "Confirm" — the job moves to the new Step</li>
    </ol>
</div>

<h5>3. Send a job back a step</h5>
<div class="manual-step">
    If there's an error, use the <strong>"Send Back"</strong> button to return the job to the previous Step,
    or <strong>"Send Back to Pre-Production"</strong> to return it to the Production menu
</div>

<h5>4. Set additional fields (Custom Fields)</h5>
<div class="manual-step">
    Click the "Fields" button on an MOU card → add the extra data your step requires
    (e.g. "Pink card number", "Interview appointment date")
</div>

<h5>5. Auto-apply MOU renewal</h5>
<div class="manual-step">
    The system <strong>auto-applies</strong> MOU renewal jobs automatically every 24 hours.
    Admin can configure this in Super Admin Settings → the Workflow section
</div>

<h5>6. Imported MOU — create a Demand Card</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Open the <strong>"Imported MOU"</strong> tab → click <strong>"Create Job"</strong></li>
        <li>Select Work Type = Imported MOU</li>
        <li><strong>Select an employer</strong> — you can type to search (Thai name/EN/code) instead of scrolling</li>
        <li><strong>Select the Imported MOU type</strong>:
            <ul>
                <li><span class="badge bg-success">Return</span> = the employee is already in Thailand → their data can be recorded immediately</li>
                <li><span class="badge bg-primary">New from Origin</span> = a new person from the origin country → no employee data yet, awaiting Demand → Name list</li>
                <li>If you're not sure yet → leave it blank; the system will show it as <span class="badge bg-warning text-dark">Pending Classification</span></li>
            </ul>
        </li>
        <li>Fill in nationality + the number of male/female workers to import</li>
        <li>Click "Create Demand Card"</li>
    </ol>
</div>

<h5>7. Change the Imported MOU type later</h5>
<div class="manual-step">
    On the Workflow "Imported MOU" tab → click the <strong>colored badge (Return/New/Pending)</strong> on the card → select a new type → click Save
</div>

<h5>8. The "Notify Out" tab — enter a date and reason before closing</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Open the <strong>"Notify Out"</strong> tab → click <strong>"+ Add Employee"</strong></li>
        <li>You can search <strong>any employee in the system</strong> (global search) — not limited to your employer scope</li>
        <li>An employee currently in a <strong>renewal / employer transfer</strong> job can still be added to notify_out (both can run in parallel)</li>
        <li>An employee already in notify_out <strong>cannot be added again</strong> until it's completed</li>
        <li>The system will <strong>auto-group by the employee's current employer</strong> (1 employer = 1 order)</li>
    </ol>
</div>

<div class="manual-step">
    <strong>Before clicking Finish on a notify_out entry:</strong>
    <ol class="mb-0">
        <li>The employee card will show a <strong>yellow bar</strong> at the bottom</li>
        <li>Fill in the <strong>notify-out date</strong> (date picker — required)</li>
        <li>Select a <strong>reason</strong> (dropdown: Resigned / Dismissed / Contract Ended / Employer Change / Absconded / Deceased) — or type your own</li>
        <li>The system autosaves every change → the badge turns to a green <strong>"Ready to Finish"</strong></li>
        <li>Click "Finish" → the system will immediately <strong>auto-update employee.terminated_at + termination_reason + status='resigned'</strong></li>
        <li><strong>If the notify-out date isn't filled in yet</strong> → you can't click Finish; it will warn "you must enter a notify-out date first"</li>
    </ol>
</div>

<h5>9. Single-card vs. multi-card tabs</h5>
<div class="manual-step">
    The Super Admin chooses when creating or editing a tab: <strong>single card</strong> — one employer keeps one card and employees are added to it (e.g. Notify In / Change Employer, Notify Out, MOU Renewal); <strong>multi-card</strong> — every job gets a new card (e.g. MOU Import). On multi-card tabs the <strong>Finish Job</strong> button closes the whole card and every still-pending employee in it; see or undo it under <strong>Completed Jobs</strong> (within 24 h). <strong>Cancel</strong> marks the card cancelled, <strong>Delete</strong> removes it (restorable from the Trash).
</div>

<h5>10. Add / rename / delete work tabs</h5>
<div class="manual-step">
    The Super Admin manages tabs from the Workflow Dashboard or from each tab page. Built-in tabs can only be renamed. Deleting a custom tab <strong>hides</strong> it — all its jobs and finance records stay intact and remain visible in Finance (with a "tab deleted" badge).
</div>

<h5>11. Teams and steps</h5>
<div class="manual-step">
    <strong>Manage Team:</strong> button on the employee card → pick or create a team; rename or delete a team from its pill (deleting only clears the label, employees stay); "No Team" removes the employee from a team. <strong>Steps button:</strong> add / rename / delete / drag to reorder steps instantly, no page reload (same window in all 4 menus).

    <br><strong>Rename a team:</strong> press the pencil on the team pill → edit the current name right in the box (delete / add letters) and save — everyone in that team gets the new name; no new team is created.
    <br><strong>Scrolling the employee cards inside an employer card:</strong> once you scroll down, a small <strong>"↑ Back to top"</strong> button appears in the middle of the frame's bottom edge (it no longer covers the operator / corner buttons of a card) · the page back-to-top buttons are smaller, and the right one sits above the chat button.
    <br><strong>Team filter + Select All:</strong> press a team pill under the card header to show only that team (several allowed) · ticking the card's "Select All" while filtered selects only the employees of the filtered teams (and of any search / other filter in use), not the hidden ones · the same in Pre-production, Registration and Renewal Resolution
    <br><strong>History (clock button on the job card):</strong> a finished employee stays in the card for 24 hours, then moves into the history popup. View one month at a time (opens on "All months", newest first — 21/12/2026: <strong>a team stays together</strong> even when its people were finished on different days, weeks or months · the team heading shows the finish date range · each card shows its finish date underneath · people with no team are grouped by finish day · teams are ordered by their most recent finish · about the 400 most recent people are shown; use the month / date filters or search for older ones) or a date range; search employees (name / passport / request no. / RA no.) and teams — typing a search looks in every month. <strong>Finished employees keep their team</strong>: renaming / deleting / changing a team only affects people not finished yet, and finished ones are found by their old team name in the history.
    <br><strong>"Completed Work History" popup:</strong> opens almost full screen and shows people as the same cards as the Employees menu (no steps), grouped by team · tick cards in the popup and the selection bar appears at the bottom centre, working the same as for the normal employee list (Download Files / Advanced Export / Advanced Edit / View Selected) · "Select All" ticks every card in the popup · a card with a <strong>red "Notified out"</strong> or <strong>yellow "Now with another employer"</strong> badge is someone no longer with this employer — check whether to include them before summarising or downloading
</div>

<h5>12. Employer "Select All"</h5>
<div class="manual-step">
    The employer checkbox selects <strong>every</strong> employee of that employer that matches the current filters, even if the card is collapsed or paginated. A badge next to it shows what is selected (All / Completed only / Not completed only / Custom).
</div>

<h5>13. Job Check Mode</h5>
<div class="manual-step">
    Click <strong>Job Check Mode</strong> in the top bar → <strong>Start</strong>: the system snapshots every employee in the 4 menus. Work normally — the tab in the mode is limited to Pre-Production / Workflow / Registration / Renewal (other tabs work as usual). <strong>Pause</strong> to work elsewhere, <strong>Resume</strong> to continue with the same snapshot. <strong>Finish</strong> downloads two Excel files — <em>with movement</em> and <em>no movement</em> (with photos, request numbers, remarks and source tab). History is kept 7 days; a forgotten session is closed automatically at 05:00.
</div>

<h5>14. Duplicate employee check</h5>
<div class="manual-step">
    When adding a new employee (Add Employee window, Excel import) the system compares passport / work permit / pink card / ID number / RA number with existing employees and warns before saving. · Typing the <strong>RA number</strong> or the <strong>Outsource login e-mail</strong> straight on a job card shows the same warning before saving — an e-mail another employee already uses cannot be saved
</div>

<h5>15. Notify In / Change Employer — notified-out employees</h5>
<div class="manual-step">
    Adding an employee from the "Notified-Out Employees" list to the <strong>Notify In / Change Employer</strong> tab moves them to the new employer and clears the notified-out status immediately. · <strong>Jobs still open in Workflow at the old employer (e.g. an unfinished notify-out) stay on their cards</strong> until someone finishes or cancels them — the card shows "Notified out" / "Now with employer: …" · finishing that notify-out job later keeps the employee active at the new employer (not notified out again) · Registration / Renewal Resolution: the employee's card stays under the old employer after the notify-out (it does not disappear) until they are added to "Notify In / Change Employer" under a new employer, then it moves to the new employer's card with its progress
</div>
<div class="manual-tip">
    <strong>Works in any order (19/11/2026):</strong> the employee moves to the new employer at once (the Employees menu finds them under the new employer) as soon as both are true, whichever happens first — (1) they are on an unfinished "Notify In / Change Employer" card of the new employer (Workflow or Pre-Production), and (2) they are notified out, or have an open job in the old employer's "Notify Out" tab · e.g. added to the change-employer card first, then notified out from the Employees menu or the notify-out job finished later — they move right then · an employee still working for the old employer with no notify-out job stays there until the change-employer card is finished (unchanged)<br>
    <strong>Change-employer job finished before the notify-out / automatic catch-up (30/11/2026):</strong> if the job at the new employer was already finished and the employee is notified out of the old employer afterwards (Terminate in the Employees menu, or finishing the notify-out job), they still move to the new employer at once — they no longer stay in Employment History · finishing the change-employer job of someone who is notified out = moved at once, no 24-hour wait · <strong>every night (02:30)</strong> the system checks back for anyone still notified out at the old employer while on a change-employer card of a new employer (their latest such job, not cancelled) and moves them there, recorded in the Activity Log — it does <strong>not</strong> move anyone whose employer was changed to somewhere else after they were put on that card (checked in the Activity Log), so nobody is sent back to an employer they have left<br>
    <strong>The notify-out job never disappears:</strong> the old employer's "Notify Out" card stays until someone finishes or cancels it, with an orange note <strong>"Changing employer — being notified in at: …"</strong> · the change-employer card shows <strong>"Notify-out job still open at the old employer: …"</strong> · a cancelled change-employer card does not count
</div>

<h5>16. Cross-date appointment search</h5>
<div class="manual-step">
    The Workflow dashboard has a search box above the appointment calendar. Type an employer name/ID, employee name, passport, or ID no. (2+ characters) and it opens a popup with every Workflow appointment matching the term, on <strong>any date</strong>, grouped by date right away (scoped to Workflow only — use the top-bar Appointment Calendar instead to search across every menu). Clear the box to go back to the selected day.
    <br><strong>Click a date to filter first (two layers):</strong> clicking a date on the calendar selects it as the first filter layer (opening that day's popup) — if you then type a search, it searches <strong>only within that date</strong>. Clicking that same date again clears the selection (closing the popup if no search is active, or switching straight back to searching every date if one is). With no date selected, search behaves exactly as before, across every date in Workflow.
</div>

<h5>17. Send employees to another tab</h5>
<div class="manual-step">
    For when the same employees continue in another Workflow tab (e.g. the employer change is done and social security comes next) — no need to open that tab and add them one by one
    <ol class="mb-0">
        <li><strong>Send:</strong> tick the employees → bottom bar <strong>Actions</strong> → <strong>Send to another tab</strong> → pick the target tab (every existing tab, including ones added later) → <strong>Send</strong> · nothing changes in the current tab</li>
        <li>Anyone who already has an open job in the target tab, or was already sent there and is still waiting, is <strong>not sent again</strong> — the system lists them with the reason</li>
        <li><strong>Receive:</strong> the target tab shows an orange number on its name and a "employees were sent to this tab" box (the Dashboard shows it too) → <strong>Open</strong> → tick the employees → <strong>Add to card</strong></li>
        <li>They go to a card of <strong>the employer of the card they were ticked on</strong> · one-card tabs: that employer's card (created if missing) · multi-card tabs: choose one of the employer's open cards or <strong>Create a new card</strong> → <strong>Confirm and add</strong></li>
        <li>Not needed → tick → <strong>Not needed (remove from list)</strong> · everyone who can manage Workflow sees and can receive them; once received they disappear for everyone</li>
    </ol>
</div>

<h4><i class="bi bi-lightbulb me-2"></i>Tips</h4>

<div class="manual-tip">
    <strong>Use multiple filters:</strong> you can select several Steps at once to see an overview
</div>

<div class="manual-tip">
    <strong>Job owner:</strong> use the "Job Owner" filter to see only the jobs handled by your own staff member
</div>
<div class="manual-tip">
    <strong>Send to a LINE chat:</strong> drag the <i class="bi bi-grid-3x2-gap-fill"></i> button on a card into the chat, or click it to copy text / a card image / share — see the Employees manual, section 11
</div>
<div class="manual-tip">
    <strong>Notify In / change employer — automatic move:</strong> 24 hours after an employee's job in this tab is finished, the system moves the employee to the job's employer (you can still restore the job during those 24 hours) and records it in the Activity Log — only for jobs finished within the last 7 days
</div>
<div class="manual-tip">
    <strong>Operator (<i class="bi bi-person-badge-fill"></i> button, bottom-right of the card):</strong> pick a user, or "Outside person (type a name)" and type any name, or "None" to clear — the same in Registration, Renewal (every tab), Pre-Production and Workflow · typed names show "(outside)" · choosing an operator never changes the card's status
</div>

<div class="manual-warn">
    <strong>Careful:</strong> moving a Step affects the notification sent to the customer — double-check before clicking
</div>

<h4><i class="bi bi-question-circle me-2"></i>Frequently Asked Questions</h4>
<dl>
    <dt>Q: A job is missing — I can't find it in Workflow?</dt>
    <dd>A: Check your filters — it may be in a Step you haven't selected; try selecting "All" or filtering by employer name</dd>

    <dt>Q: Can I add a new Step?</dt>
    <dd>A: Yes — contact an Admin to add it through the Step settings menu</dd>

    <dt>Q: Can I delete a Step that's currently in use?</dt>
    <dd>A: No — the jobs inside it would get stuck; move them to another Step first</dd>

    <dt>Q: The notify-out job of an employee who moved employer is still in the tab?</dt>
    <dd>A: Yes — it is <strong>no longer auto-cancelled</strong>. The old employer's notify-out job stays until someone finishes or cancels it (the card shows "Now with employer: …") · finishing it keeps the employee working at the new employer, not notified out again</dd>

    <dt>Q: Can I do a manual notify_out from the Employees menu?</dt>
    <dd>A: Yes — Employees menu → "Notify Out" button → enter the date + reason (Workflow isn't required; you can do it directly there if you need it done quickly)</dd>
</dl>

<h5>16. "Notify In BT.52 / BT.55 / BT.56" tab (built-in tab 5)</h5>
<div class="manual-step">
    <ul class="mb-0">
        <li><strong>What it is for:</strong> the follow-up of the "Notify In / Change Employer" tab — employees <strong>finished</strong> there (including those still in the 24-hour countdown) continue here for the BT.52 / BT.55 / BT.56 notifications · the tab can be renamed but not deleted</li>
        <li><strong>Add Employees:</strong> press <strong>"Add Employees"</strong> → the list is grouped by the <strong>new employer</strong> (e.g. employer A 3 people, employer B 1) → tick people, a whole employer, or "Select All" → <strong>"Create cards"</strong> = one card per employer · people already added are not offered again · only employees finished after this tab was introduced are listed</li>
        <li><strong>A new card every round:</strong> when more of employer A's employees are finished later and you use "Add Employees" at the top, they get a new card; earlier cards are left alone</li>
        <li><strong>Add to an existing card:</strong> to keep them on the same card (e.g. 3 people in the morning, 2 more finished in the evening) press <strong>"+ Add"</strong> on that employer's card header → the window shows only that employer's employees not yet on any card → tick → <strong>"Add to this card"</strong> (cards not yet finished only) · people added later do not have the steps already ticked, so the card's step button shows as not complete again — press that step once more to give it to everyone</li>
        <li><strong>Return to list:</strong> the <strong>"Return to list"</strong> <i class="bi bi-arrow-return-left"></i> button on an employee card (in place of "Back to Prep", which this tab does not have) takes the employee off this card and back into the "Add Employees" list — for a wrong pick, or to split one employer into 2 cards · <strong>not a cancel</strong> (no cancelled entry), the employee's data is not changed · they can be added to the same card or a new one · the card history records who took them off / added them and when</li>
        <li><strong>Steps are ticked on the employer card:</strong> the "Card steps" row under the card header — ticking applies to <strong>every</strong> employee on the card, unticking removes it for everyone · employee cards only show the steps · name / add steps with the <strong>Steps</strong> button (no steps at first)</li>
        <li><strong>Finish:</strong> <strong>Finish Job</strong> on the card finishes everyone at once (undo within 24 hours) — it only closes the job; employee data is not changed (they already moved employer in the change-employer tab) · cancel / delete card and "Completed Jobs" work like the MOU Import tab</li>
        <li><strong>Team from the change-employer tab:</strong> the team set in "Notify In / Change Employer" comes along — the employee card shows a purple "Team (change employer): …" badge · under the employer card header are chips for <strong>every team</strong> of that employer (from all its cards in this tab, finished or in progress)</li>
        <li><strong>Filter by team:</strong> clicking a team chip shows that team's employees <strong>from every card</strong> of the same employer (finished cards too); people from another card carry "From another card: …" · no other team mixes in unless you tick more than one (multi-select, like the change-employer tab) · clearing the filter = back to that card's own employees</li>
        <li>Search, filters and status badges work like the other tabs</li>
    </ul>
</div>

<div class="manual-tip">
    <strong>Details on the employee card:</strong> under the name the card shows up to 6 details — the same set as the Employees menu cards (Super Admin picks and orders them under Super Admin Settings → "Employee Card Details") · nationality always shows · each detail has a <strong>copy button</strong> <i class="bi bi-copy"></i> — one click copies it, no text selecting · editing the employee updates the card right away
</div>

<div class="manual-tip">
    <strong>Info panel on the job card:</strong> appointment · Outsource login (email / code) · RA no. · request no. · worker reference no. · note sit in one box in the middle of the card with the same label and field style (3 columns on wide screens, 2 on medium, 1 on phones) · the pencil / copy buttons and the appointment-done switch work as before · every field stays on one line — long text (e.g. appointment place, note) ends with … and <strong>shows in full when you point at it</strong>, so the card never grows taller (the pencil still edits the whole text) · editing the appointment date: type the digits only, e.g. <code>090620261430</code> → 09/06/2026 14:30 (no need to type "/" or ":")
</div>

<div class="manual-tip">
    <strong>Job card colours:</strong> the left bar and the glow show the status — amber = in progress, green = finished, grey = cancelled, cyan = Pre-Production · hovering lifts the card with a coloured shadow
</div>
