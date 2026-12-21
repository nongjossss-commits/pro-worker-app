{{-- User Manual: User Management (English) --}}

<h4><i class="bi bi-person-fill-gear me-2"></i>What is this menu?</h4>
<p>
    The <strong>"User Management"</strong> menu is used to create/edit/delete
    system <strong>user accounts</strong> and assign a <strong>Role</strong> to each person,
    plus view the <strong>Permissions</strong> for each Role at the bottom of the page
</p>

<h4><i class="bi bi-person-check me-2"></i>Who can access this menu?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> — can access</li>
    <li>(Super Admin sees all super-admin users; Admin sees everyone except super-admins)</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>What the page looks like</h4>
<ol>
    <li><strong>Search bar</strong> + filter by role — type part of a name or email and matching suggestions appear instantly (no need to type the full name); click a suggestion to filter the list right away</li>
    <li><strong>Role tabs</strong> — Super Admin, Admin, Caretaker, Staff, Employer</li>
    <li><strong>User table</strong> — name, email, status, actions</li>
    <li><strong>"Roles & Permissions" section</strong> at the bottom (only visible to those with the manage-roles permission) — view all roles + their assigned permissions</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>How to use it</h4>

<h5>1. Create a new user</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Click "+ Add New User"</li>
        <li>Fill in the name, email, password</li>
        <li>Select a Role (e.g. Staff, Caretaker)</li>
        <li>Click "Save" — the user can now log in</li>
    </ol>
</div>

<h5>2. Change a user's Role</h5>
<div class="manual-step">
    Click the user's name → select a new Role → Save
</div>

<h5>3. Enable/disable an account (Status)</h5>
<div class="manual-step">
    Click the Status switch on the user's row — Active = can log in, Inactive = cannot log in
</div>

<h5>4. Reset a password</h5>
<div class="manual-step">
    Click the name → click "Change Password" → enter a new one → Save
</div>

<h5>5. View permissions for each Role</h5>
<div class="manual-step">
    Scroll down to the bottom of the page — the "Roles & Permissions" section shows every role + the permissions attached to it
</div>

<h5>6. Per-user permissions</h5>
<div class="manual-step">
    The user edit page lists permissions you can grant or revoke per person: <strong>Update progress steps</strong> (tick steps; Admin/Staff by default, not Caretaker) · <strong>Edit employees</strong> (employee data, appointments, logins — separate from ticking steps) · <strong>Manage workflow</strong> (create jobs, configure steps and notifications) · <strong>Manage finance</strong> (pricing, billing, payments) · <strong>Move attachment files</strong> (the Super Admin can delegate it to specific Admin/Staff).
</div>

<h5>7. Employer accounts and Pro Walker Labour accounts</h5>
<div class="manual-step">
    <strong>Employer</strong> accounts see only their own company data and cannot open the work menus (Pre-Production / Workflow / Resolutions). Pro Walker Labour accounts (accounting / shareholder / team lead / team member) can only be created by the Super Admin and only access the Labour module.
</div>

<h5>8. Login and security</h5>
<div class="manual-step">
    Closing the browser or app always requires a new login; if no page of the program is open for more than 5 minutes the user is signed out automatically. "Remember me" remembers the email on that device only (save the password with the browser). Too many wrong passwords in a row temporarily blocks login attempts.
</div>

<h4><i class="bi bi-lightbulb me-2"></i>Tips</h4>

<div class="manual-tip">
    <strong>The 5 Roles in Pro-Worker:</strong>
    <ul class="mb-0 mt-1">
        <li><span class="manual-role">Super Admin</span> — full access to everything</li>
        <li><span class="manual-role">Admin</span> — full access except Super Admin Settings</li>
        <li><span class="manual-role">Staff</span> — day-to-day work (employees, employers, finance)</li>
        <li><span class="manual-role">Caretaker</span> — manages employees (cannot delete)</li>
        <li><span class="manual-role">Employer</span> — a customer who logs in to view their own data</li>
        <li><strong>Finance officer (expense claims)</strong> and <strong>Authorised approver of expense claims</strong> — ticked per user by a Super Admin (Admin does not get them automatically) · <strong>Linked staff record (signature)</strong>: a Super Admin picks a "staff record" with a saved signature — it is printed on expense claims where this user signs (requester / approver / payer) · not linked = the account name is printed · one staff record links to one account only · <strong>Super Admins can approve expense claims by default</strong> (2026-11-30) — another Super Admin can untick "Authorised approver of expense claims" on the user's edit page to take it away from that ID, and tick it again to give it back</li>
        <li><strong>No charge: request / approve / cancel</strong> (2026-11-30) — Super Admins have it · Admin / Staff only when a Super Admin ticks it for them · nobody approves their own request — it must be another person with the right (see the Finance manual)</li>
        <li><strong>Employees cancelled in Registration Resolution: view / return to the Employees menu</strong> (2026-12-08) — Super Admins have it · Admin / Staff only when a Super Admin ticks it for them · once ticked, the menu appears in the sidebar (see the Registration Resolution manual, section 6)</li>
        <li><strong>Use the AI assistant</strong> (2026-12-09) — small robot button at the bottom right: ask how to use any menu, or ask it to find / count / summarise workers, then press Download Excel (one file per employer in a zip is possible) · the assistant only sees what that user can see in the program, read only — it cannot change or delete data · Super Admins have it · Admin / Staff only when a Super Admin ticks it for them · works while the office AI computer is on (green light on the button); otherwise questions wait in the queue</li>
        <li><strong>The AI assistant understands names typed differently</strong> (2026-12-17) — small typos, different spacing or an English acronym typed in Thai letters (e.g. "ซีเคเอ็ม" = CKM) are matched to the nearest name · sure = it uses that employer and says the full name · unsure = it asks back with a numbered list; just reply with the number (e.g. "2")</li>
        <li><strong>Teach the AI once, everyone benefits</strong> (2026-12-17) — teach in the chat in plain words, e.g. "from now on, for expiring documents check both passport and visa", or correct an answer ("no, the right way is …") → the AI writes it in the shared knowledge book ("The AI wants to ask" page, Knowledge tab) and uses it for everyone in every chat · people who can edit employees = used at once · others = waits for approval (press "Turn on") · picking an employer from the AI's numbered list teaches the AI that name, so nobody is asked again</li>
        <li><strong>The AI assistant takes you to the menu</strong> (2026-12-17) — ask "where is the Renewal Resolution menu?" / "which menus can I open?" → buttons that open that menu (only menus you may open) · ask "where is MAY LWIN OO in the work?" → the AI lists where the worker is and at which step, with buttons to the employee record / Workflow card / Pre-Production / resolution tab, already filtered to that worker</li>
        <li><strong>Send files to look at, ask about or keep — not every file is a command</strong> (2026-12-17) — attach a photo, PDF or Excel in the chat and just ask, e.g. "is anything wrong in this passport photo?" · "this is a correct receipt example, sum up the key points" · "translate this document" → the AI looks at the real picture and answers in the chat, nothing is saved · type "keep it for now" / "for reference" = the AI only keeps the files and does nothing yet · files you sent are kept for 3 hours: ask more without attaching again (e.g. "is the name in the picture spelled right?"), give a command (e.g. "then create new employees from these files, employer AAA") or press a button under the answer · attaching files without typing anything = the AI first asks whether to look, work or keep · everyone who uses the AI assistant can send files to look at; creating/updating employees still needs the same rights as before</li>
        <li><strong>Create employees from documents (AI)</strong> (2026-12-09) — in the AI assistant window press "From documents" → choose the employer and upload one PDF/photo file per employee (name the file after the employee) · the office AI computer reads every page: passport number / date of birth / expiry from the MRZ strip, sorts passport / visa / receipts / cards, crops the full open passport onto A4 and the card front and back, then makes a "draft" for you to check · yellow fields = the AI is not sure; pages it could not place, or that belong to someone else, are in "Not attached" — files can be moved between slots (several files in one slot become one PDF) · nothing is saved until you press "Confirm — create this employee", which saves through the normal Add Employee form (a duplicate passport number is asked first) · needs the "Use AI assistant" and "Create employees" permissions · the AI computer must be on; if it is off, the set waits in the queue</li>
        <li><strong>Update existing employees (AI)</strong> (2026-12-09) — in the AI assistant window press "Update data" · <b>From the customer's Excel</b>: choose the employer and upload the file (any column order, Thai / English / Chinese) → step 1 check which column is which (yellow = the AI is not sure; the layout is remembered for that employer) → step 2 choose which empty fields to fill → step 3 check before / after and press "Save ticked items" · rules: an empty Excel cell never erases data · only empty fields are filled, and only for people matched with certainty (two key numbers match, or one number plus name / birth date) · a different value is never overwritten unless you tick it · no new employees are created · <b>Receipts / request forms → job cards</b>: choose the menu (Workflow, Pre-Production, Registration Resolution, Renewal Resolution) + employer (+ work type / resolution tab) and upload → the AI computer reads the request number, RA / ID no., employer number and amounts, and matches open cards → tick "Do this one" to put the request number on the card and attach the file · documents under another employer (the old employer before a move) never put their request number on the card · a card that already has a different request number is not overwritten · a slot that already has a file always asks Replace or Add to it · needs the "Use AI assistant" and "Edit employees" permissions · every change is written to the activity log (old → new)</li>
        <li><strong>AI document hub</strong> (2026-12-09) — the "Document hub" button in the AI assistant window (a red number = jobs waiting for approval, on the robot button and on this button) · everyone with "Use AI assistant" + create/edit employees sees the same queue (only employers they look after); anyone free can check and approve with their own login · tabs "Waiting for approval" / "Approved" and filters "All work" / "Imported by me" · every job shows "Imported by", and each employee "Approved by … on …" · a set whose files are all created moves to Approved by itself; otherwise press "Finish this set" · only the importer or a Super Admin can delete a set</li>
        <li><strong>Sending files in the AI chat</strong> (2026-12-09) — press "Attach" (paper clip), drag files onto the window, or paste a picture (Ctrl+V): PDF, photos, Excel and ZIP (no need to unzip: one folder in the ZIP = one employee), then type the request in plain words, e.g. "create these 3 employees for employer AAA" · "these 5 photos are one employee, create in Workflow change of employer, employer AAA" · "change-of-employer receipts, attach in Workflow, employer BBB" · a customer Excel + employer name = update existing employees · if something is missing (employer / create or attach / are several photos one person / menu or work type) the AI asks back with buttons · then it goes to the document hub with an "Open" button — nothing is saved until someone approves in the hub · no menu named = employee list only</li>
        <li><strong>Set updates from the AI chat</strong> (2026-12-09) — type in the AI chat without attaching files, e.g. "change-of-employer set, 5 people from 3 days ago, start date 15, please update" · "set #12 put department Packing" · "employees whose work permit expires 11/12/2026 were renewed for 1 year, please update" → the AI finds the people (a hub set or a condition) and makes a before/after "proposal" per person (empty fields ticked · different existing values not ticked) · nothing is saved until someone checks and saves · if the set is unclear the AI asks with buttons · Buddhist-era years are accepted and converted to C.E. (all employee dates are always stored in C.E.) · clean old data: "convert B.E. dates in the system to C.E."</li>
        <li><strong>The AI wants to ask (knowledge book)</strong> (2026-12-10) — "The AI wants to ask" button on the AI document hub · every night the AI reads how the team edits employees and asks when unsure: a value it filled that someone corrected, two fields that are usually edited together, an expiry date close to (but not on) a resolution group date · answer in plain words; tick "remember" to add it to the knowledge book the AI reads before every reply · "not important" = never ask again · the "Knowledge book" tab lets you add / turn off / delete knowledge, or type in the chat "Remember that …" · the "This week" tab summarises the AI's work and where it still makes mistakes · the AI changes no data from this page · needs "Use AI assistant" and "Edit employees"</li>
        <li><strong>AI assistant and Workflow</strong> (2026-12-10) — ask e.g. "who in BBB's change-of-employer jobs has no request number yet" · "who has an appointment tomorrow" · "who is still at step 1" (answered as a table, within the asker's rights) · set appointments, e.g. "put appointment 15/12/2026 09:00 location Employment Office Area 3 for Workflow change of employer, employer BBB, those without an appointment" → per-card proposal (cards that already have another appointment are not ticked) → press "Save ticked appointments" · tick steps, e.g. "tick step 1 for AUNG, MYA employer BBB" or "set #12 tick up to step 2" → proposal → "Tick the selected steps" (needs the right to tick progress steps · it only ticks; it never finishes the job or moves the employer) · always name the employer or the set number</li>
        <li><strong>Half-screen document viewer</strong> (2026-12-10) — on the draft review and update-from-documents pages, click a document picture → it opens large on the right half, so you can fill in the form on the left at the same time · click the same picture again / ✕ / Esc to close · arrows = next page · zoom and rotate · the AI notes which page you were looking at when you filled each field, so it learns faster</li>
        <li><strong>AI Enhance for employee photos uses the graphics card</strong> (2026-12-10) — in the photo crop window, press "AI Enhance" → if the office AI computer is on, the photo is sharpened by its graphics card in a few seconds ("Waiting in line" while it reads other documents) · if the AI computer is off, the server does it the old way automatically (slower) · "Cancel" works at any time · the photo is not kept after the result is returned</li>
        <li><strong>Employee photos on the office AI computer</strong> (2026-12-16) — (1) <b>AI Enhance</b> restores faces the original way again (redraws eyes/nose/mouth from the blurry face) on the graphics card · (2) <b>Remove / white / blue background</b> uses a person-aware AI, so shoulders and arms that blend into the background are kept (AI computer off = the old in-browser cutter) · (3) new <b>🪪 AI ID photo layout</b> button: straightens, sizes the head and centres the face on a plain background without changing the face; Undo works; if the body is cut off AI draws the shoulders/chest, and the arrow next to the button lets AI dress the person in a white shirt or a business suit (or lay out only); the face always stays the real photo; ~10-40 s per photo; check before saving; needs the AI computer on · <b>Update</b>: the newer AI redraws the whole photo (~30-90 s) but keeps the real face details (moles, lines, the same skin tone — lighting only evened out); shirts/suits vary so not everyone wears the same; in the arrow menu choose <b>Person in the photo</b>: from employee data (default) / woman / man — e.g. a woman with tied-back hair</li>
        <li><strong>Edit everything in the proposal + the AI learns from it</strong> (2026-12-10) — on the update-from-documents page: edit any value · fill fields the AI missed under "Other fields you can fill in" · choose the file slot for each page (or do not attach) · when you save, the AI remembers which slot this kind of page belongs to and where the number you typed is in the document, so it gets it right for the next person (only document numbers and dates; no real employee values are stored)</li>
        <li><strong>The AI understands everyday wording</strong> (2026-12-10) — attach files and type naturally, e.g. "just moved from another company, please handle" / "new passport arrived, change it" / "whose is this?" · when unsure, the AI computer in the office works out what you mean (about 1–5 s), continues and shows why 💡 · if the AI computer is off, it checks whether the people are already in the system</li>
        <li><strong>Ask in the chat with files</strong> (2026-12-10) — e.g. attach a passport and type "is this employee already in the system?": the AI does not ask back, waits for the reading and answers in the chat: already in (which employer) / probably / not yet, and how many fields the document can fill · (2026-12-17: files sent with no text → the AI first asks whether to look, work or keep) · nothing is saved until you open the link and approve</li>
        <li><strong>Pick the employer by typing to search + name suffix</strong> (2026-12-21) — when the AI asks which employer new employees belong to, there is a search box with a list to click (search by Thai name, English name, name suffix or company registration number · Enter = first item) · employer names everywhere in the program and in the AI's answers show the name suffix, e.g. "ABC Co., Ltd. (Branch 2)", so employers with the same main name can be told apart · searching by the suffix finds them too</li>
        <li><strong>AI document handbook — teach the AI one document type at a time</strong> (2026-12-21) — "The AI wants to ask" page → "AI document handbook" → "Add document type": name it (e.g. work permit card, resolution 24 Sep 2024, front), choose the category (passport / visa / work permit / pink card / receipt / resolution document / other) · set the work permit type to choose when employees are created/updated · the period this form is used (after the end date the AI treats it as an old form) · the hand-over between resolutions · notes · upload samples (several PDFs with many pages, or photos) → drag on the picture to box each piece of information, choose which field it is (passport No., name, date of birth, work permit No. …) and explain it; drag a box to move it, drag its corner to resize, then press "Save this page" · edit any time · people who use the AI assistant and can edit employees can teach · this is the teaching step — next the AI will use the handbook when it reads real documents</li>
        <li><strong>More documents for existing employees</strong> (2026-12-10) — top card on "Update data with AI": send passports, visas, pink cards, work permits, receipts (mixed, many people) without choosing a menu or work type · the AI finds each person, fills empty fields and empty file slots · a newer document (expires later) is proposed to replace the old value and file (ticked, can untick) · people not found → the button at the bottom creates them as new employees · or attach files in the chat and type "update employee data"</li>
        <li><strong>Morning report · AI accuracy · Changes made by AI</strong> (2026-12-10) — new tabs on "The AI wants to ask": <em>Morning report</em> (every day at 06:20 the AI checks expired documents, resolutions not started / without appointment, missing data, and prepares change proposals to approve · "Ask the AI for the list" button) · <em>AI accuracy</em> (how often each field is read right — check low ones carefully) · <em>Changes made by AI</em> (who approved, old → new value) · if the office AI computer stops taking work for 5 minutes, super admins get a phone alert</li>
        <li><strong>Sharper employee photos on the AI computer's graphics card</strong> (2026-12-10) — when the AI computer has the sharpening tool installed, the draft page shows two photos: "Original" (selected by default) and "Sharpened (AI)" · click to see it large · choose the sharpened one only if the face still looks exactly like the person · the original is never changed</li>
        <li><strong>Checking payment slips against DOE receipts (finance)</strong> (2026-12-10) — on "Update data with AI" use the card "Check payment slips against DOE receipts", or attach files in the chat and type "check slips" (ตรวจสลิป) · send slips and receipts together (mixed is fine) · the AI pairs them by request number, or by amount and date · a slip 10 baht higher than its receipt is the payment fee and counts as correct · the report lists slips whose amount differs or cannot be read, receipts without a slip, and totals · report only, nothing in the program is changed</li>
        <li><strong>AI assistant and resolution tabs (registration / renewal)</strong> (2026-12-10) — ask e.g. "registration 31/03/2027, who has not started" · "who has no appointment" (table shows the current step and appointment) · commands containing the word "resolution" (มติ), e.g. "put appointment 20/12/2026 09:00 for registration resolution 31/03/2027 employer BBB, those without one" or "tick step 2 for AUNG, MYA registration resolution 31/03/2027 employer BBB" → proposal → approval · it only ticks, never finishes · name the tab and the employer (or employees)</li>
        <li><strong>Creating employees from documents into a chosen menu</strong> (2026-12-09) — on the draft page choose "When confirmed, create in:" Employee list only / Workflow / Pre-Production (+ work type) / Registration / Renewal Resolution (+ tab) — defaults to what was asked in the chat · Workflow/Pre-Production: the employee is created and added to that employer's job card of that work type (through the menu's own add-existing-employee step); a warning shows if they already have an open card of that type · Resolutions: the employee is created inside that tab (through the resolution menu's own add-employee step)</li>
        <li><strong>More fields on the AI draft</strong> (2026-12-09) — open "More employee fields" under the main fields: Thai name, parents' names, height, weight, phone · passport issue date/place, visa details · department, job title, start date, employee code, work permit issue date, 90-day report · RA No., tax ID, social security, bank — filled from documents where they can be read (e.g. RA No. from request forms/receipts); the rest can be typed before confirming · insurance, login and other files are set on the employee page after creating</li>
        <li><strong>AI draft remembers typing and page moves</strong> (21/12/2026) — <b>Typing memory:</b> values people type or correct before confirming are remembered; next time, click the field to get a "Typed before — click to use" list (fields with memory show a clock icon · keep typing to filter · ✕ removes a mistyped value) · only fields whose values repeat between workers: visa / work permit expiry, visa endorsement date, work permit issue date, start date, 90-day report, passport issue place, visa type, visa issue place, department, job title, bank, RA No. · names, passport / work permit / card numbers, date of birth, phone and bank account are <b>not</b> remembered (they belong to one person) · <b>Page moves:</b> when the AI puts a page in the wrong slot and someone moves it, the system remembers the page layout <b>and the words on the page</b> (owner's name and numbers removed), plus what the AI thought it was and where it put it · next time the same kind of document, even scanned differently, goes where people put it, with the badge "Placed as staff did before" · summary: "AI learning" → "AI accuracy" → "Pages people moved to another slot"</li>
        <li><strong>Account security (2026-12-01):</strong> self sign-up is closed — new accounts are made by an Admin / Super Admin in this menu only · an account without a role cannot sign in (it is signed out with a message) · customer (employer) accounts see only their own data and can only use tickets, chat, profile / password and document downloads · caretakers act only on the employers they look after · script / web-page / program files (.php .html .svg .js .exe …) cannot be uploaded anywhere · menu passwords: at most 10 tries a minute</li>
        <li><strong>Employee document files (trial 2026-12-01):</strong> photos and documents (passports, ID cards, signatures, slips …) open only for signed-in people allowed to see that customer — staff use every page as before, but a file link copied to an outsider no longer opens (sign-in needed) · the brand logo stays open · <strong>Super Admin → Activity Logs → "File access history"</strong>: who opened which employee's file, which day, how many times (search by name / passport)</li>
    </ul>
</div>

<div class="manual-warn">
    <strong>Careful:</strong> don't give the <strong>Admin</strong> role to anyone who isn't a manager — Admin can delete and edit everything
</div>

<h4><i class="bi bi-question-circle me-2"></i>Frequently Asked Questions</h4>
<dl>
    <dt>Q: I deleted the wrong user, can I get them back?</dt>
    <dd>A: Go to Central Trash → click restore (Super Admin only)</dd>

    <dt>Q: Can I change what permissions a Role has?</dt>
    <dd>A: Not through the UI — this requires the command line (Tinker) or editing the Seeder</dd>

    <dt>Q: Why can't my Staff user access certain menus?</dt>
    <dd>A: Check the "Roles & Permissions" section — see what permissions Staff has; if something's missing, ask a Super Admin to add it</dd>
</dl>

<div class="manual-tip">
    <strong>View replaced files (kept 30 days):</strong> Super Admin always can — an admin or other user only when a Super Admin ticks this permission on their user page (like "Move Attachment Files")
</div>
