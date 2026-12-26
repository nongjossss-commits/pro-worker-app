{{--
    User Manual: Employees (English)
--}}

<h4><i class="bi bi-people-fill me-2"></i>What is this menu?</h4>
<p>
    The <strong>"Employees"</strong> menu is the database of foreign workers (Myanmar/Laos/Cambodia) managed by the office.
    It stores basic information (full name, nationality, passport number, visa, work permit, MOU contract)
    and links to the <strong>employer</strong> the employee is working for.
</p>

<h4><i class="bi bi-person-check me-2"></i>Who can access this menu?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> — full access, including terminate/restore/permanent delete</li>
    <li><span class="manual-role">Staff</span> — can view / add / edit, cannot permanently delete</li>
    <li><span class="manual-role">Caretaker</span> — can view / add / edit + terminate employees</li>
    <li><span class="manual-role">Employer</span> — can only see their own employees</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>What the page looks like</h4>
<ol>
    <li><strong>Filter bar</strong> at the top — filter by nationality, visa status, employer, search by name/passport number · the <strong>nationality box</strong> lists every nationality in the world (4 languages) — type part of a name to narrow the choices (Thai/English/Myanmar/Chinese all work, e.g. "camb", "japan") or press the ▾ arrow to scroll the full list · clicking the empty box shows "Recently selected" (the last 4 this browser picked), then the main nationalities (Myanmar, Lao, Cambodian, Vietnamese) · the <strong>expiry date box</strong> (end of the filter bar) finds employees whose work permit <em>or</em> visa expires on the chosen date</li>
    <li><strong>Search box</strong> — type part of an employee or employer name and matching suggestions appear instantly (no need to type the full name); click a suggestion to filter the list right away · <strong>clicking an employee suggestion shows only that employee</strong>, even if others (at other employers) share the name · pressing Enter without picking shows everyone matching the typed text · notified-out employees are not in this list (they are in the "Notified-Out Employees" menu) — when the typed text matches someone notified out, the suggestions add them at the bottom under <strong>"Notified out (date)"</strong>; clicking opens the Notified-Out Employees menu on that person · searches name (Thai / English), passport no., work permit no., ID no., RA no., pink card no. and <strong>request no.</strong> — including the request no. on Workflow / Pre-Production work cards and on registration / renewal resolution cards · the suggestions shown while typing use the same rules as pressing Search · <strong>Text cut off with "…"</strong> (e.g. a long employer name) — point at the suggestion (or move to it with the arrow keys) and a box pops up beside it with the full text, so you can be sure before picking</li>
    <li><strong>Two search boxes</strong> — box 1 takes an employee (name / passport / any number), an employer or a job owner; pick from the list: an employee = only that person, an employer = only that employer, a job owner = every employer under them (typing and pressing Enter searches the typed text) · box 2 opens once box 1 has a value and narrows box 1's result further, with the same kinds of text</li>
    <li><strong>Status tabs</strong> — Active / Terminated / Contract Ended / Trash</li>
    <li><strong>Filter by Address</strong> — choose province → district → sub-district from the employers' addresses (only addresses present in the current list are offered) · changing the province clears the old district/sub-district · searching or using other filters keeps the address filter · in English (or another non-Thai language) place names show in English when an English name was recorded · the same filter works in Employers, Incomplete Data, Notifications, Workflow, Pre-Production, Registration/Renewal Resolutions and Groups/Teams</li>
    <li><strong>Employee cards</strong> — shown as a grid of same-height tiles that <strong>fill each row edge to edge</strong> with no empty strip on the right · the tile colour shows the work in progress (purple = registration resolution, pink = renewal resolution, yellow = Workflow, cyan = Pre-Production, grey = none) as a top colour bar, a glow behind the photo and a matching border · an employee in several kinds of work at once (e.g. changing employer in Workflow AND in Renewal resolution) gets <strong>every colour, side by side</strong> — not blended: the top bar is split into sections, the photo ring is split, and the left / right glow use different colours · hovering lifts the tile with a coloured shadow and a light sweep (light and dark mode) (a bigger screen or zooming out adds a tile as soon as one more fits — each gets a little narrower; zooming in shows fewer, wider tiles; one on phones · a short list of 1–2 keeps normal-size tiles instead of stretching across the row); long text: the employer name is shortened with … but its magnifier stays, detail lines wrap to 2 lines (hover for the full text) · each tile has the photo (flag at the card's left edge, nationality right of the photo in the selected language), the name with the 🔍 preview button right after it, the employer, up to 6 detail lines (by default passport no., passport expiry, work permit type and 90-day report — Super Admin can change them under Super Admin Settings → "Employee Card Details": up to 6, in any order), a box with any work in progress (room for 3 status labels; long text is shortened with … — hover for the full text; the tile never grows), and the buttons at the bottom · the select tick box is in the top-right corner · choose 25 / 50 / 100 per page with the buttons on the right — the last choice is remembered in that browser (it stays after refreshing or reopening; each menu remembers its own; first time = 100) · the same layout is used in Employment History, the employer page's Employees tab and Groups &amp; Teams (Workflow / Pre-Production / Registration / Renewal resolution keep their cards but show this same set of details) · every detail has a <strong>copy button</strong> <i class="bi bi-copy"></i> — one click copies it, no text selecting</li>
    <li><strong>Job status badges on a card</strong> (e.g. "Processing: MOU renewal", "Preparing: …", the name of a registration / renewal resolution tab) — click to go to that employee's job card in that menu, even when the employer card is on page 2 or later (the right page opens by itself) and, in registration / renewal, even past the employer's first 100 employees · an employee whose resolution was saved keeps the badge for 24 hours (green card); then the badge goes, as the card moves to the job history · <strong>Rest the mouse on a badge (26/12/2026)</strong> = a long popup with all steps of that job card: ticked steps in the same colour as on the job card (Workflow / Pre-Production = green · Registration / Renewal = the step's own colour), the rest empty, with "x of y steps ticked" — see at once how far the employee is without opening the menu (view only; nothing can be ticked in the popup) · works wherever the badge shows, e.g. Employees, Notifications, employee cards on the employer page · phones / touch screens have no popup: tapping the badge goes to the job card as before</li>
    <li><strong>"+ Add New Employee"</strong> and <strong>"Import from Excel"</strong> buttons in the top-right corner</li>
    <li><strong>Back to the same spot after a "Manage selected" tool:</strong> e.g. Automated PDF, Advanced Edit — when done (or cancelled) you land back on the same page with the employer cards you had open opened again, scrolled back to where you were (the page and the list inside the card), and your selection still ticked, ready to carry on · opening the menu normally still starts at the top</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>Common tasks</h4>

<h5>1. Add an employee one at a time</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Click <strong>"+ Add New Employee"</strong> in the top-right corner</li>
        <li>Fill in the basic info — full name (Thai/English), gender, nationality (type to search or pick from the full list — same as the filter), date of birth</li>
        <li>Fill in the <strong>passport</strong> number + expiry date</li>
        <li>Select the <strong>employer</strong> this employee works for</li>
        <li>Upload a photo + documents (passport copy, visa, work permit) as available</li>
        <li>Click <strong>"Save"</strong></li>
    </ol>
</div>

<div class="manual-tip">
    ⌨️ <strong>Type dates as plain digits in every date box of the program</strong> — no need to type "/" yourself, it goes in automatically: type <code>09062026</code> → <strong>09/06/2026</strong> (2-digit day, 2-digit month, 4-digit year A.D.) · date + time boxes (e.g. appointments) keep going: <code>090620261430</code> → <strong>09/06/2026 14:30</strong> · typing "/" yourself still works (<code>9/6/2026</code> → 09/06/2026) · a single digit that can only be a one-digit day or month (e.g. day 4, month 7) gets its leading 0 · once complete the calendar jumps to that day · an impossible date (e.g. 31/02/2026) turns red, is <strong>not accepted</strong> and shows "Invalid date" so you can fix it (before, it silently became another day) · phones show the number keypad · picking from the calendar works as before
</div>

<div class="manual-tip">
    💡 <strong>The add / edit / preview employee pages are split into tabs</strong> — no scrolling, just click the tab you need:
    <strong>Personal Information</strong> (photo, names, date of birth, nationality, phone + login information) · <strong>Passport, Visa &amp; Work Permit</strong> (passport + passport type for Myanmar / Cambodian workers, visa, visa expiry · work permit in this order: permit type → work permit no. → ID number → pink card no. → issue / expiry date, 90-day report, RA number, position, job description) ·
    <strong>Employment &amp; Insurance</strong> (start date / work age, request no., tax ID, worker code, department, bank · insurance) · <strong>Attached Files</strong> (the number = files attached)
    · <strong>each box is sized for its content</strong> (age / height small, dates short, names / job description long) and boxes flow in order across the full width (the next box moves up onto the row while it fits — no empty gaps) — a big screen or zooming out fits more per row, zooming in fewer, boxes never stretch · the photo sits top-right of the personal tab and every section moves up beside it (no empty band)
    <ul class="mb-0 mt-2">
        <li>At the top is a <strong>profile header</strong> — photo, name, employer, date of birth (age), nationality, passport number and expiry badges for passport / visa / work permit / 90-day report:
            <span class="text-danger">red = expired</span> · <span class="text-warning">yellow = expiring soon (30 days; 90-day report 15 days)</span> · <span class="text-success">green = valid</span> · grey = not filled in</li>
        <li>The <strong>Save</strong> button stays at the bottom of the screen on every tab — it saves all tabs at once</li>
        <li>If a field is missing or wrong, its tab opens automatically and shows a <strong>red dot</strong> · fields still missing (yellow icon) are counted on the tab</li>
        <li>On a phone, swipe the tab bar left/right</li>
        <li>The <strong>Attached Files</strong> tab is split into <strong>Main Documents</strong> (1–8) and <strong>Other Documents</strong> (9–18) with an "Attached x/y" counter — each slot is a small card: green edge + "Attached" = has a file (👁 view · PDF · ✏️ edit) · <strong>Choose file / Replace file</strong> and 📷 scan/take photo · after picking a new file the card turns blue and shows its name (uploaded when you press Save) · <strong>Other documents 9–18</strong>: the slot title is the document name (default = what Super Admin set under Settings → Attachment Files Settings); press ✏️ next to it to rename it for this employee only (Enter = OK, Esc = cancel) — advanced download / export / edit use the central names Super Admin set</li>
        <li><strong>Preview</strong> (🔍 button): 2 tabs — <strong>Employee Data</strong> shows everything on one page — the personal details (employer, <strong>the employer's tax ID</strong>, English / Thai name, date of birth, age, gender, nationality, plus height, weight and parents when recorded) are in the <strong>profile header next to the photo</strong>, each with a copy button, and are not repeated below; then (contact &amp; login · passport · visa · work permit · employment · insurance) and <strong>Attached Files</strong> · the window is wide and almost full height, and fields flow to fill each row by window width / zoom (2 columns on phones) · frequently used fields (passport no., passport expiry, visa endorsement date / no., visa expiry, work permit no., ID number, pink card no., work permit expiry, 90-day report) are <strong>highlighted</strong> · every filled value has a <strong>copy button</strong> ⧉ after it — one click copies the value as shown, ready to paste (the button turns into ✓ and "Copied!" appears); empty fields have none · the Attached Files tab shows small boxes — with a file = green + "View"/"PDF", no file = faded "No Document" · the profile header and tab bar stay in place; long content scrolls inside the frame · the employer preview works the same way</li>
        <li><strong>Copying the name in the preview:</strong> the copy button next to the employee's name (English / Thai) copies <strong>the name only</strong>, without the title (MR. / MISS. / นาย / นางสาว) — the screen still shows the title</li>
        <li><strong>Attachment missing from the server:</strong> if the record says a file was attached but the server doesn't have it, that slot in the preview turns red "File missing from the server" (not "No Document") · replaced or removed files are kept for 30 days — users with the permission open them from the "Replaced files" button under the attachments tab</li>
        <li><strong>Two people editing the same employee:</strong> if someone else saved a field while your edit form was open and you did not change that field, their value is kept (your form's old value doesn't overwrite it) and a message lists those fields · fields you changed yourself are saved as usual</li>
        <li>The preview has an <strong>"Edit"</strong> button at the top right (for users allowed to edit) — it opens the edit page; after saving or cancelling you return to the same page and the preview reopens with the latest data</li>
    </ul>
</div>

<h5>2. Import employees in bulk (Excel Bulk Import)</h5>
<div class="manual-step">
    Best for employers bringing in many employees at once
    <ol class="mb-0 mt-2">
        <li>Click <strong>"Import from Excel"</strong></li>
        <li>First download the <strong>"Template"</strong> file — the sample has the column headers the system requires</li>
        <li>Fill in employee data in Excel following the column headers (1 person per row)</li>
        <li>Upload the file back into the system</li>
        <li>Check the <strong>preview</strong> before confirming — the system shows the records to be added and warns about any errors</li>
        <li>Click <strong>"Confirm"</strong> — the system adds all of them at once</li>
    </ol>
</div>

<h5>3. Terminate / end contract</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Open the card of the employee to be terminated</li>
        <li>Click <strong>"Terminate / End Contract"</strong></li>
        <li>Select a reason + the termination date</li>
        <li>Click <strong>"Confirm"</strong> — the status changes to "Terminated" and no longer counts toward the active quota</li>
    </ol>
    <div class="manual-tip mt-2 mb-0">
        <i class="bi bi-info-circle-fill"></i> <strong>Tip:</strong>
        A terminated employee isn't gone — they stay under the "Terminated" tab and can be restored if re-hired
    </div>
</div>

<h5>4. Restore a terminated employee (Reinstate)</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Click the <strong>"Terminated"</strong> status tab at the top</li>
        <li>Find the employee you want to restore</li>
        <li>Click <strong>"Reinstate"</strong></li>
    </ol>
</div>

<h5>5. Permanently delete an employee (Force Delete)</h5>
<div class="manual-warn">
    <strong>Admin/Super Admin only</strong> — used for employees entered by mistake or duplicated; once deleted it <strong>cannot be undone</strong>
    <br>
    Steps: go to the "Trash" tab → click the permanent delete icon → confirm twice
</div>

<h5>6. Duplicate employee check</h5>
<div class="manual-step">
    Every way of creating an employee (this menu, Workflow / Pre-Production, Registration / Renewal, Excel import, Sales transition) compares passport / work permit / pink card / ID number / RA number with existing employees and warns before saving (warning, not a block). Excel import and Sales transition ask you to tick "continue anyway".
    <br><strong>Saved twice protection (22/12/2026):</strong> if the same person (same passport / ID number / pink card / work permit number) was saved within the last 10 minutes — a double click, pressing again on slow internet, or an error screen although it was saved — the system <strong>does not save it again</strong> and says when and by whom it was saved (no document numbers: same name, same employer, within 2 minutes) · applies to every menu that adds employees · the Save button works once and shows "Saving…" · several staff saving different employees at the same time is not affected · Workflow: if a save fails half-way nothing is left behind, you can save again straight away
</div>

<h5>7. Not found? — notified-out employees</h5>
<div class="manual-step">
    This menu shows active employees only — search does not include notified-out / registration-cancelled employees either (they are in the <strong>"Notified-Out Employees"</strong> menu).
    But when a typed name or number matches someone notified out, the suggestions list them at the bottom under <strong>"Notified out (date)"</strong> — clicking opens the Notified-Out Employees menu on that person, so nobody thinks the record is missing.
    · If an employee finished "Notify In / Change Employer" but still shows as notified out at the old employer, ask the system administrator to check.
</div>

<h5>8. Move attachment files for many employees (Super Admin)</h5>
<div class="manual-step">
    Tick employees → <strong>Move Attachment Files</strong> → choose source/target slots and mode: swap / move & delete source / merge into B (combines both PDFs). Applies only to the selected employees; the Super Admin can delegate this to specific Admin/Staff users.
</div>

<h5>9. Work permit types</h5>
<div class="manual-step">
    The "work permit type" list is managed by the Super Admin in Settings (add / rename / reorder). Renaming updates existing employees automatically; a type still in use cannot be deleted; "Other" with free text is always available.
</div>

<h5>10. Editing the employee photo (crop window)</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li><strong>Rotate / adjust angle</strong> — the empty corners after rotating are filled with the chosen background colour (white by default), not grey/black</li>
        <li><strong>Auto Face Center Crop</strong> — frames the photo ID-style with the face centred; works in every browser (the first use may take a few seconds)</li>
        <li><strong>White BG / Light Blue BG</strong> — the background is removed and filled automatically</li>
        <li>If the cut is wrong (e.g. an arm or shoulder is missing), press <strong>Refine / Edit Mask</strong>:
            <ul>
                <li><strong>Ghost</strong> — shows the original photo faintly behind, so you can see what was cut away</li>
                <li><strong>Restore</strong> — paint over the ghost to bring wrongly removed parts back · <strong>Erase</strong> — remove leftovers</li>
                <li><strong>Smart Edge</strong> (on by default) — put the centre of the brush on the area to erase/restore; the brush edge may overlap, it stops at the outline by itself</li>
                <li><strong>Magic Wand</strong> — one click erases a whole area of similar colour</li>
                <li>Mouse wheel = zoom · hold Space or right-drag = move · <kbd>[</kbd> <kbd>]</kbd> = brush size · <kbd>Ctrl</kbd>+<kbd>Z</kbd> = undo</li>
            </ul>
        </li>
        <li>Press <strong>Apply Changes</strong> — the photo gets the chosen background colour straight away (no need to press the background button again)</li>
    </ol>
</div>

<h5>11. Sending an employee / employer to a chat (LINE etc.)</h5>
<div class="manual-step">
    Employee and employer cards have a <i class="bi bi-grid-3x2-gap-fill"></i> button (bottom-right of the card) — in Employees, Employers, Notifications, Pre-Production, Registration/Renewal Resolution, Workflow, the appointment calendars, Incomplete Data and tickets.
    <ol class="mb-0 mt-2">
        <li><strong>Drag</strong> the button into a LINE chat (on a computer) or another app — it arrives as readable text: name, nationality, passport, expiry dates… (dropping it on the in-app chat still gives the usual card)</li>
        <li><strong>Click</strong> the button for a menu:
            <ul>
                <li><strong>Copy as text</strong> — then press <kbd>Ctrl</kbd>+<kbd>V</kbd> in the chat</li>
                <li><strong>Copy as card image</strong> — a brand-coloured card with the photo and data; press <kbd>Ctrl</kbd>+<kbd>V</kbd> in the chat</li>
                <li><strong>Save card image</strong> — a PNG file to forward</li>
                <li><strong>Share…</strong> (phone/tablet) — opens the device share sheet; pick LINE</li>
                <li><strong>The employee's e-mail password:</strong> if the employee has an e-mail password on file, Copy as text / Copy as card image / Save card image first ask whether to <strong>hide</strong> it (the default) or <strong>show</strong> it on the card · drag-and-drop and the share sheet never include it · when shown, the activity log notes "e-mail password included"</li>
            </ul>
        </li>
        <li><strong>"Open job card" link:</strong> copied / shared text ends with a 🔗 link (the card image prints it too, but an image cannot be clicked) · it goes straight to that employee's job card, highlighted — the card in the menu it was sent from (Workflow / Pre-Production / a Registration or Renewal tab) while they are still there, otherwise their open job, otherwise their card on the employer page · needs a login with access to that employee (signed out = log in first, then back to the card) — outsiders see nothing</li>
        <li>From Notifications the text includes the reason, e.g. "⚠️ Visa expiry: 28/01/2026 (overdue 242 days)"</li>
        <li><strong>Admins</strong> choose which fields may be sent — click <i class="bi bi-grid-3x2-gap-fill"></i> → <strong>Share settings</strong> (the name is always included)</li>
        <li><strong>Per-menu data:</strong> request no., appointment, team and remarks come from the card being sent — a Workflow / Pre-Production job uses its own, a Registration / Renewal tab uses that tab's, the Employees menu uses the employee record · ticked fields with no value yet show "-"</li>
        <li>Every share is recorded in the <strong>Activity Log</strong> (type "share"): who sent whose data, and how</li>
    </ol>
</div>
<div class="manual-warn">
    Once data is in LINE or another app the program can no longer control it (personal data — PDPA). Send it only to people who need it.
</div>

<h5>12. Attached files: see the pages · point to magnify · Ctrl+V adds pages</h5>
<div class="manual-step">
    <ul class="mb-0">
        <li><strong>Pages on the card:</strong> a card with a file shows its pages — 1 page = 1 picture, 2 pages = 2 pictures, as many as the card's width allows (a wide screen or zooming out makes the cards wider, so more pages show); more pages than fit → the last picture shows "+number"</li>
        <li><strong>Point = magnify:</strong> point at a page and it grows about 6× (not full screen); move the mouse away and it shrinks back · a file with more pages than shown: pointing at it opens a row of <strong>all its pages</strong> above — move up and point at each page to magnify it</li>
        <li><strong>Click = view</strong> in the same window (no new tab), at the page clicked · go to the other files with &lt; &gt; or the arrow keys (Esc closes)</li>
        <li><strong>Also in the employee preview</strong> (Attached Files tab) — see the documents without pressing "View" ("View" / PDF are still there for a closer look) · the preview window takes nearly the whole screen and follows its size / the zoom — a wide screen shows more data and more pages</li>
        <li><strong>Ctrl+V / dropping files ADDS, it does not replace:</strong> click the card (dashed outline) and press Ctrl+V — if it already has a file, the document check window opens with all its pages + the pasted ones after them; sort / remove / edit, then Save · "Replace file" still replaces</li>
        <li><strong>In the document check window</strong> (also after pressing Edit on a file) Ctrl+V adds a copied picture / file as new pages</li>
        <li><strong>Employee photos:</strong> click the photo on an employee card (Employees, Pre-Production, Workflow, resolutions) or at the top of the preview / edit page = view it in the same window (no new tab) · right-click it to copy / save it as before, or use the download button at the top right · the <strong>medical certificate and insurance document</strong> show their pages in the preview too, like on the edit page</li>
    </ul>
</div>

<h4><i class="bi bi-lightbulb me-2"></i>Things to know / Tips</h4>

<div class="manual-tip">
    <strong>Maximum employee quota:</strong> Super Admin can limit the number of active employees
    (set in Super Admin Settings → Quota Settings) — if the quota is full, you cannot add new employees
</div>

<div class="manual-tip">
    <strong>Employees vs. Delegates:</strong> "Employee Info" in the left menu for some roles
    actually refers to <strong>employer Delegates</strong>, not migrant workers — these are two separate menus
</div>

<div class="manual-tip">
    <strong>Visa/passport nearing expiry:</strong> the system automatically alerts you in <strong>Notifications</strong>
    when something is about to expire — check every morning
</div>
<div class="manual-tip">
    <strong>Capturing / importing documents — changing the page order ("Review documents" screen):</strong>
    <ul class="mb-0 mt-1">
        <li><strong>Just drag:</strong> drag a page with the mouse to where it should go (phone: press and hold, then drag) — it takes that position and the others shift, e.g. drag the first page onto the last one = moved to the end</li>
        <li><strong>Or press "Sort Pages":</strong> tap the pages in the new order (1, 2, 3 …) and press <strong>✓ Confirm</strong> at the top — while sorting, <strong>"Save" is locked</strong> until you confirm or cancel (so nothing is saved with an unconfirmed order)</li>
    </ul>
</div>
<div class="manual-tip">
    <strong>Advanced Export / Advanced Edit / Advanced Download — tick in order:</strong> the order you tick is the order used — a number badge shows on each item (1, 2, 3 …) and the "Order:" row above sums it up
    <ul class="mb-0 mt-1">
        <li><strong>Advanced Export:</strong> Excel columns run left → right in that order (Photo can be anywhere — no longer forced to the first column) · <strong>Advanced Edit:</strong> the edit table's columns follow it · <strong>Advanced Download:</strong> documents follow it, no. 1 first / on top — for "Merged PDF" and "Merged PDF (Individual)"</li>
        <li><strong>Advanced Export — employees of several employers:</strong> if the picked employees belong to more than one employer, pressing "Export Selected" asks how to arrange the Excel — <strong>One file, grouped by employer</strong> (each employer gets a blue heading, the column headers and its own numbering from 1, with an empty row between employers) · <strong>One file per employer</strong> (a ZIP with one Excel per employer, named after the employer) · or <strong>One list in the order selected</strong> as before · with a single employer it exports straight away</li>
        <li><strong>Advanced Download — employees of several employers:</strong> pressing "Start Download" asks whether to use <strong>a folder per employer</strong> — if so, the ZIP has a folder "Employer name (n people)" holding that employer's employees (numbering starts at 1 in each folder) · Merged PDF gives one PDF per employer inside its folder · "All together" = as before</li>
        <li><strong>File names (Advanced Export / Download):</strong> "Employer name (n people) year-month-day hour.minute.second" when everyone is from one employer · with several employers it starts with "Advanced Export" / "Employee documents" instead · each employer's file or folder inside a ZIP also ends with (n people) · if the very same name comes up again (made in the same second), (1), (2) … is added · <strong>Files / folders inside (26/12/2026):</strong> spaces, no underscores (_), e.g. folder "1. Mr. AUNG KO 14", files "passport ….pdf" / "work permit ….pdf"</li>
        <li>Click an item that is already ticked → "Change order no. N?" → OK removes it from that number, <strong>the others keep their numbers</strong>, and the next item you tick becomes no. N (with several gaps, the lowest is filled first)</li>
        <li><strong>"Clear and pick again"</strong> unticks everything and starts again at 1 · every window opens empty (nothing pre-ticked) — just tick from no. 1; closing and reopening starts empty again</li>
    </ul>
</div>
<div class="manual-tip">
    <strong>Advanced download as one PDF / one PDF per person:</strong> PDFs from scanners or phone apps (newer PDF format) are converted automatically before merging · PDFs with stray data in front of the file are read too · a file that still can't be merged (e.g. an iPhone HEIC photo) is <strong>never left out</strong>: "one PDF" then gives a ZIP = the merged PDF + the originals in the folder "ไฟล์ที่รวมเข้า PDF ไม่ได้" (files that could not be merged), with a notice page in the PDF where that document belongs · the per-person option puts the original in the ZIP · the Download Center shows "Some files were not included — see details" listing who and which document (also selected employees deleted meanwhile) — the ZIP option always contains every original file
</div>
<div class="manual-tip">
    <strong>Downloading many employees:</strong> after you press start, the file is built in the background — the Download Center shows progress (e.g. "Processing... 120/500") and starts the download by itself when ready (keep the Download Center open) · if you close it, come back and press Download in the list within 24 hours · a "merge into one PDF" too large for the server's memory is split into several PDFs in a ZIP (same order) instead of failing
</div>

<div class="manual-warn">
    <strong>Before permanently deleting an employee:</strong> make sure no Production / Workflow job or tax invoice
    still references this employee
</div>

<h4><i class="bi bi-question-circle me-2"></i>Frequently Asked Questions</h4>

<dl>
    <dt>Q: I can't add an employee, it shows "quota exceeded"?</dt>
    <dd>A: The system quota is full — contact Super Admin to increase it, or terminate old employees no longer in use</dd>

    <dt>Q: Why does the Excel import show an error?</dt>
    <dd>A: Check that the column headers in your Excel file match the downloaded template exactly — don't rename the columns</dd>

    <dt>Q: An employee moved to a new employer?</dt>
    <dd>A: Edit the employee → change "Employer" to the new one → Save</dd>

    <dt>Q: I only see employees from one company?</dt>
    <dd>A: If you're logged in with the "Employer" role, you'll only see your own employees — you need an Admin/Staff role or higher to see everyone</dd>
</dl>

<div class="manual-tip">
    <strong>Selection and your place:</strong> ticked employees are remembered when you change page (page 1 → 2), switch tabs or refresh — the bar counts every page, and download / export / edit use the whole selection until you press <strong>Clear Selection</strong> · after saving / deleting / cancelling / editing and coming back, or a refresh, the page returns to the card you were working on (open job cards are reopened) · moving an employee to the trash removes the card in place, without a refresh
</div>
