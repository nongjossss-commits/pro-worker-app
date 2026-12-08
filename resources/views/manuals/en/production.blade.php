{{-- User Manual: P Production (English) --}}

<h4><i class="bi bi-clipboard-data-fill me-2"></i>What is this menu?</h4>
<p>
    The <strong>"P Production"</strong> menu is the hub for all jobs currently being processed by the office —
    from a new customer that closed via the Sales menu → entering document preparation (Pre-Production)
    → then handed off to Workflow for further processing
</p>

<h4><i class="bi bi-person-check me-2"></i>Who can access this menu?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> <span class="manual-role">Staff</span> — full access</li>
    <li><span class="manual-role">Caretaker</span> — can do day-to-day work (employee data, appointments) but cannot change workflow structure or finance data; ticks steps only when granted the "update progress steps" permission</li>
    <li><span class="manual-role">Employer</span> (customer account) — cannot open this menu</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>What the page looks like</h4>
<ol>
    <li><strong>Summary stat cards</strong> at the top — jobs nearing deadline, in progress, awaiting review</li>
    <li><strong>The "Not Started" number on the scoreboard</strong> — counts only employees <strong>not yet finished</strong> who haven't ticked the first step (same as Workflow) · finished employees are not counted · click it to filter; the list matches the number</li>
    <li><strong>Step numbers on the scoreboard:</strong> count people whose latest ticked step is that step, including people finished within the last 24 hours (green card still shown) but not those already moved into history · click a number to filter; the cards and the names inside them match the number</li>
    <li><strong>Search box</strong> — type part of an employer or employee name and matching suggestions appear instantly (no need to type the full name); click a suggestion to filter the list right away · searches name (Thai / English), passport no., work permit no., ID no., RA no., pink card no. and <strong>request no.</strong> — including the request no. on Workflow / Pre-Production work cards and on registration / renewal resolution cards · the suggestions shown while typing use the same rules as pressing Search</li>
    <li><strong>Two search boxes</strong> — box 1 takes an employee (name / passport / any number), an employer or a job owner; pick from the list: an employee = only that person, an employer = only that employer, a job owner = every employer under them (typing and pressing Enter searches the typed text) · box 2 opens once box 1 has a value and narrows box 1's result further, with the same kinds of text · inside an employer card, a term that matches the employer / job owner shows all of its employees; a term that matches an employee shows only the matching ones</li>
    <li><strong>Filter bar</strong> — filter by employer, job owner, job type (MOU/Visa)</li>
    <li><strong>Job cards</strong> — each card shows the sales rep's photo + employer name + number of employees + each step's status</li>
    <li><strong>"Send to Workflow" button</strong> — sends the job into the Workflow process (only for roles with the approve-production permission)</li>
    <li><strong>Employer cards with nobody in progress</strong> (everyone finished / cancelled, or the <strong>employees were deleted to the trash</strong>) — greyed out, count 0, always at the bottom · cards with people in progress come first (by employer code) · deleted people are not counted and come back when restored from the trash</li>
    <li><strong>Back to the same spot after a "Manage selected" tool:</strong> e.g. Automated PDF, Advanced Edit — when done (or cancelled) you land back on the same page with the employer cards you had open opened again, scrolled back to where you were (the page and the list inside the card), and your selection still ticked, ready to carry on · opening the menu normally still starts at the top</li>
    <li><strong>"Expenses" button on employee cards:</strong> record the work's costs (e.g. change of employer fee, insurance) with the payee's QR / account and proof-of-work files — any number of times until the card is finished · the "Manage selected" bar has "Record expenses (one shared payment channel)" (several people, one QR) and "Create expense claim" (accounting) — details in the Finance manual, section 13</li>
    <li><strong>Expense status on the card:</strong> the "Expenses" button counts each status — <span class="badge bg-warning text-dark">2</span> not claimed yet · <span class="badge bg-info text-dark">1</span> on a claim, not paid yet · <span class="badge bg-success">✓1</span> paid (point at it for the amounts) · yellow while something is not claimed, green outline when all paid · more filters: <strong>Not claimed yet / On a claim, not paid yet / Partly paid / All paid</strong> (one paid + one not claimed counts in "Not claimed yet" and "Partly paid") · the expense window: totals per status, a "All paid" / "Partly paid" line, a clear status on every expense, the claim number opens it in Finance (the whole claim, other people's expenses too), approved / paid expenses show who approved, when and who paid, the account and the proof of payment (slip / receipt) to click and view — while the Finance menu is not unlocked with its password, a link to the claim instead</li>
    <li><strong>Shortcut to Expense Claims / deleting expenses (2026-12-04):</strong> in a card's "Expenses" popup, an expense not claimed yet has <strong>"Go to Expense Claims"</strong> (a group expense: <strong>"Group on Expense Claims"</strong>) — it opens the Expense Claims page showing just that expense / the whole group, already ticked and ready to claim · or tick several employees → "Manage selected" → <strong>"Open on the Expense Claims page"</strong> (people with nothing waiting are named) · a group expense has <strong>"Remove from group"</strong> (deletes that person's expense in the group — nothing stays waiting to be claimed) and the group window has <strong>"Delete the whole group"</strong> · expenses already on a claim cannot be deleted (remove them from the claim first) · the popup header has <strong>"Go to the job card"</strong> to come back to this card from any page</li>
    <li><strong>"Work expenses" filter:</strong> above the employer list — all / recorded / not recorded yet (with counts) — filters the employee cards of the employer cards that are open, to see who has no expense recorded yet</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>How to use it</h4>

<h5>1. Open a job to view its details</h5>
<div class="manual-step">
    Click a job card → opens the Edit Job page with multiple tabs: Employees, Documents, Finance, Timeline
</div>

<div class="manual-tip">
    <strong>Make a job from picked employees (Create Project page):</strong> tick employees in Employees / Employers / Groups / Notifications and press create job → <strong>pick the work type (required)</strong> → Standard (one employer) or Independent (several employers — one card per employer) → the job is added to that work type's tab in Pre-Production, as when adding employees here (someone already on an open job of that kind is not added twice) · (2026-12-01: this page used to hang on create — fixed)
</div>

<h5>2. Edit each employee individually</h5>
<div class="manual-step">
    On the "Employees" tab — each employee card has buttons for edit, view documents, upload photo.
    Use the <strong>Document Scanner</strong> to capture photos straight from the camera into the system
</div>

<h5>3. Add a Custom Field</h5>
<div class="manual-step">
    Some jobs need extra special data — click the "Fields" button on the card → add the new field you need
    (e.g. "Medical certificate number", "Orientation date")
</div>

<h5>4. Send a job to Workflow</h5>
<div class="manual-step">
    Once the documents are ready → click <strong>"Send to Workflow"</strong>
    <div class="manual-warn mt-2 mb-0">
        <i class="bi bi-exclamation-triangle-fill"></i>
        Only for roles with the <code>approve-production</code> permission (Admin/Super Admin)
    </div>
</div>

<h5>5. Send the whole batch at once (Bulk Send)</h5>
<div class="manual-step">
    If there are multiple employees under the same MOU — click "Send Whole Batch" on the MOU card to send them all at once
</div>

<h5>6. The Financial tab on a job</h5>
<div class="manual-step">
    When you open Edit Job → click the <strong>"Financial"</strong> tab, or click "Finance" on the employer's card
    <ul class="mb-0">
        <li>You can <strong>create multiple financial tabs</strong> within a single job (e.g. "MOU Myanmar Service Fee", "Employer Change Installment")
            — click <strong>"+ Add Tab"</strong> → name the tab (required — cannot be blank / cannot duplicate)</li>
        <li>Click the <i class="bi bi-pencil-square"></i> icon, or <strong>double-click the tab name</strong>, to rename it</li>
        <li>Click the <i class="bi bi-trash"></i> icon to delete a tab (a confirmation showing the impact appears)</li>
    </ul>
</div>

<h5>7. Set per-head pricing + installment notes</h5>
<div class="manual-step">
    In the Financial tab, select the <strong>"Per-head"</strong> mode:
    <ul class="mb-0">
        <li><strong>Tax per installment (2026-11-30):</strong> each installment's Payment History has a <strong>"Tax of this installment"</strong> box — VAT on/off, rate, price includes VAT, withholding tax (WHT) on/off and rate · it shows before VAT / VAT / total / WHT / net on its documents · used for the documents made from that installment (its invoice, the receipts / tax invoices of its payments) · <strong>the amount to collect, the balance and the status of the installment do not change</strong> · the tab's settings ("Advance &amp; Tax") are for the <strong>Document Center</strong>'s documents and the starting values of new installments · installments made before the update got the tab's settings of that day (their documents print exactly as before); changing the tab's settings later does not touch them</li>
        <li><strong>Quotation from the price tiers:</strong> Document Center → Quotation → <strong>"Choose price tiers / employees..."</strong> → type the number of people for each price, or "Pick employees" by name (the number follows — one person, one price) → show the total / attach the list of employees picked / include the advance items → "Make the quotation" · the tab's tax settings · a printed document, nothing saved</li>
        <li><strong>Price tiers = the price options of this tab (2026-11-30):</strong> just a price + a note — <strong>employees are no longer put in a tier first</strong> (the employee button is gone) · "On installments" shows how many employees on the installments use that price · below: total employees / on installments / not on an installment yet / no price yet · <strong>"On installments" and "No price yet" count installments not fully paid yet</strong> — a fully paid one leaves the count, so the numbers go up and down with the open work (fully paid ones: the "Fully paid" tab) · "Not on an installment yet" = employees never put on any installment</li>
        <li><strong>"+ Add installment":</strong> every employee of this job card not on an installment of this tab yet is listed straight away → each one ticked gets a tier box next to the name (or "No price yet") · <strong>"Price for everyone ticked"</strong> sets them all at once · the amount follows at once (no price yet = not counted) · someone put in a tier the old way gets that tier chosen for them</li>
        <li><strong>Price later:</strong> an installment with people without a price shows a yellow "No price yet: N" badge — press it (or Payment History → Edit Employees), press <strong>"Set price"</strong> on that person's row, pick the tier → Update · the amount is recalculated · "No price yet" takes the price off again</li>
        <li><strong>Total receivable</strong> (per-head) = the prices of the employees on installments with a price · the finance status on the employee card changes once the employee is on an installment · the price on an installment stays — changing a tier later does not change installments already made · existing data: employees put in a tier before keep that price; existing bills keep their prices</li>
        <li>Add pricing tiers — each tier has a price + a <strong>note</strong></li>
        <li>Click the <strong>note box</strong> or the <i class="bi bi-pencil-square"></i> icon to open a larger popup editor (500-character counter + Ctrl+Enter to save)</li>
        <li>This note also appears on any invoice/receipt issued for that tier</li>
        <li>Click <i class="bi bi-trash"></i> to delete a tier — a confirmation appears, warning if employees are still assigned to it</li>
    </ul>
    <br><strong>Fully paid installments:</strong> in "Installments & Payments" a fully paid installment stays under <strong>Current items</strong> for 24 hours (with a "Moves to Fully paid in N h" label), then moves to the <strong>Fully paid</strong> tab — open that tab to look back or issue documents as before. Totals and the financial summary still count every installment. If an installment becomes unpaid again (e.g. a payment is deleted) it returns to Current items by itself. In the Fully paid tab pick the <strong>month fully paid</strong> (opens on the latest month) with its installments / net amount / received totals; "All months" shows a monthly summary table — click a month to open its installments.
    <br><strong>Left column in tabs:</strong> <strong>Pricing</strong> (mode + tiers) · <strong>Advance &amp; Tax</strong> (advance payments + VAT / WHT) · <strong>Summary</strong> (financial summary) · <strong>Documents</strong> (quotation / invoice / tax invoice / receipt + bill to) — switch at the top instead of scrolling · the strip under the tabs always shows grand total receivable / total paid / balance due · the save button is on the Pricing and Advance &amp; Tax tabs (saves both) · each tier's note box is as tall as its text (one line when short)
    <br><strong>"Fixed Total" mode — now supports several items:</strong> this is no longer a single amount field — click <strong>"Add Item"</strong> to add as many rows as needed, each with its own <strong>amount + note</strong> (e.g. "Transport 5,000", "Lunch 3,000"). The system sums every row into the Total Project Value automatically.
    <br><strong>Using fixed-total items in an installment:</strong> when you click <strong>"+ Add Installment"</strong> while in Fixed Total mode, you get a checklist of saved items to pick for that installment — tick as many as you need, the amount sums automatically, and each item prints as its own line on the invoice/receipt (no longer combined into one comma-separated line). <strong>An item that's already part of an installment disappears both from that checklist and from the Pricing tab on the left</strong> (the Pricing tab only lists items not yet used) so it can't be billed twice by accident — just like a per-head employee who's already been billed. Delete that installment and the item reappears on the Pricing tab immediately, ready to pick or edit (price, note) once more. The "Grand Total Receivable" strip at the top always keeps counting items that are already in use (it never shrinks when part of the project gets billed); the "Total (not yet billed)" figure under the Pricing tab's list only counts what's still showing there.
    <br><strong>Additional charge (Payment History & Details):</strong> each installment's "Payment History & Details" screen has an <strong>"Additional Charge"</strong> card next to the discount card — enter a reason (e.g. "Transport", "Meals") and an amount, then click "Add to this bill" → <strong>each one is its own line</strong> listed under the button (✕ removes it) and added to the Total (shown as "work + additional charges") · press "Update" to save · the printed bill / invoice has <strong>a row for each one</strong>, so the rows add up to the total · individual collection: each one is a row after the employees, money received for it is entered like for a person · one that already received money can't be removed (delete that payment first) · ticking employees on/off never drops them from the total · older bills that had them written into the notes ("+ Transport: ฿500.00") were turned into separate lines automatically (same amount)
    <br><strong>Changing the employees of an installment (Edit Employees):</strong> the list shows only this installment's employees · <strong>tick one off</strong> = the row turns red "Leaves this installment when you press Update" → after Update they are off the installment, back to "not billed yet", their price tier can be changed and they can be added again (at the then-current tier price) · or press <strong>"Change price tier"</strong> on that row and pick another tier = they stay on this installment at the new price (the tiers must be saved) · <strong>"Add employees"</strong> at the top = employees who have a price and are on no installment yet, press + to add (green row "New") · the Total recalculates at once · someone <strong>already paid for individually</strong> on this installment can't be taken off (delete those payments first) · a per-head bill keeps at least one employee · every row of the installment has a <strong>"Change price"</strong> button — the price can change even <strong>after money was received</strong> (a higher price = the installment owes again) · when a lower price leaves <strong>more money received than the new total</strong>, a warning shows and Update asks what to do with the extra: <strong>keep it as extra income</strong> (a line "Overpayment kept as income" is added to the bill) · <strong>refund it to the customer</strong> (pick the date and the account it was paid back from — posted as an expense in the books) · <strong>use it for another bill of this employer</strong> (one that still owes enough — no money moves in the bank) · or (individual collection) <strong>count it toward others on this bill</strong> who still owe · a bill never holds more money than it is worth, and nobody is paid for above their price · the entries made (refund / move / within-bill) show in the payment list with a label, can't be edited or get a receipt — delete = undo (a move between bills is undone on both) · a bill with money moved from or to it can't be deleted until the move is undone · someone <strong>cancelled after being billed</strong> (cancelled in Workflow, the whole card cancelled, or cancelled in Registration / Renewal) stays on their installment with the same amount, labelled "Cancelled" (in individual collection too) — the Cancelled view lists only them · to charge a cancelled person another price, add them to an installment from "Add employees" (labelled) · someone <strong>deleted</strong> (in the trash — deleted on a Workflow card or from the Employees menu) after being billed stays on their installment with the same amount, with a red "Deleted" label, and the employee list printed with the bill shows "(ถูกลบ / Deleted)" after the name · deleted people are not offered for new installments
</div>

<h5>8. Teams in Pre-Production</h5>
<div class="manual-step">
    Click <strong>Manage Team</strong> on the employee card → pick or create a team; employees are grouped by team like in Workflow. Rename/delete a team from its pill; "No Team" removes the employee from a team.
</div>

<h5>9. Manage preparation steps (Steps button)</h5>
<div class="manual-step">
    Add / rename / delete / drag to reorder preparation steps in one window, no page reload (Pre-Production steps are separate from Workflow steps).
</div>

<h5>10. Multi-card tabs and Send to Workflow</h5>
<div class="manual-step">
    On <strong>multi-card</strong> tabs (e.g. MOU Import) each card is sent to Workflow as its own job and is never merged with another card of the same employer.
</div>

<h5>11. Duplicate check + Job Check Mode</h5>
<div class="manual-step">
    Adding a new employee warns when passport / work permit / pink card / ID number / RA number matches an existing employee. This menu is one of the 4 menus covered by <strong>Job Check Mode</strong> (see the Workflow manual). · Typing the <strong>RA number</strong> or the <strong>Outsource login e-mail</strong> straight on a job card shows the same warning before saving — an e-mail another employee already uses cannot be saved
</div>

<h4><i class="bi bi-lightbulb me-2"></i>Tips</h4>

<div class="manual-tip">
    <strong>Check overall status at a glance:</strong> the card's color shows urgency — yellow = nearing deadline, red = past deadline
</div>

<div class="manual-tip">
    <strong>Pre-Production vs. Workflow:</strong> jobs in this menu are in Pre-Production (document preparation).
    After clicking Send to Workflow, the job moves into the "Workflow" menu
</div>
<div class="manual-tip">
    <strong>Send to a LINE chat:</strong> drag the <i class="bi bi-grid-3x2-gap-fill"></i> button on a card into the chat, or click it to copy text / a card image / share — see the Employees manual, section 11
</div>
<div class="manual-tip">
    <strong>Operator (<i class="bi bi-person-badge-fill"></i> button, bottom-right of the card):</strong> pick a user, or "Outside person (type a name)" and type any name, or "None" to clear — the same in Registration, Renewal (every tab), Pre-Production and Workflow · typed names show "(outside)" · choosing an operator never changes the card's status
</div>

<div class="manual-warn">
    <strong>Careful:</strong> once a job has been sent to Workflow, it can no longer be edited in Production — edits must be made in Workflow instead
</div>

<h4><i class="bi bi-question-circle me-2"></i>Frequently Asked Questions</h4>
<dl>
    <dt>Q: Why don't I see the "Send to Workflow" button?</dt>
    <dd>A: Your role doesn't have the approve-production permission — ask an Admin to add it</dd>

    <dt>Q: Where did the job go after I clicked Send to Workflow?</dt>
    <dd>A: It moved into the "Workflow" menu — filter by employer name to find it</dd>

    <dt>Q: An employee resigned while their job was still in Production?</dt>
    <dd>A: Open the employee's card → click "Terminate" — the job is automatically removed from Production</dd>
</dl>

<div class="manual-tip">
    <strong>Details on the employee card:</strong> under the name the card shows up to 6 details — the same set as the Employees menu cards (Super Admin picks and orders them under Super Admin Settings → "Employee Card Details") · nationality always shows · each detail has a <strong>copy button</strong> <i class="bi bi-copy"></i> — one click copies it, no text selecting · editing the employee updates the card right away
</div>

<div class="manual-tip">
    <strong>Job card colours:</strong> the left bar and the glow follow the renewal progress — brand colour = preparing, green = finished, grey = cancelled · hovering lifts the card with a coloured shadow
</div>
