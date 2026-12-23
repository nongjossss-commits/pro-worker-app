{{-- User Manual: Finance (English) --}}

<h4><i class="bi bi-cash-coin me-2"></i>What is this menu?</h4>
<p>
    The <strong>"Finance"</strong> menu is the office's central accounting/finance hub —
    including the Ledger, Tax Invoices, Withholding Tax (WHT) issuance,
    Tax Reports (PP.30, PND.3/53), Bank Reconciliation, and the Audit Log
</p>

<h4><i class="bi bi-person-check me-2"></i>Who can access this menu?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> — full access</li>
    <li><span class="manual-role">Staff</span> — partial access (depends on the <code>manage-finance</code> permission)</li>
    <li><span class="manual-role">Caretaker</span> <span class="manual-role">Employer</span> — no access</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>Sections of the Finance menu</h4>
<ol>
    <li><strong>Ledger</strong> — records all income/expenses, organized by date</li>
    <li><strong>Tax Invoices</strong> — create/view/print tax invoices + payment methods</li>
    <li><strong>WHT (Withholding Tax)</strong> — records 3%/5% WHT received + issues documents</li>
    <li><strong>Tax Reports</strong> — PP.30 + PND.3/53 — monthly summaries for tax filing</li>
    <li><strong>Bank Reconciliation</strong> — reconciles bank account balances with system records</li>
    <li><strong>Audit Log</strong> — view the full history of changes to financial data</li>
    <li><strong>Monthly Bundle</strong> — download a ZIP of all month-end closing documents</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>Common tasks</h4>

<h5>1. Record new income</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Go to Ledger → click "+ Record Entry"</li>
        <li>Select "Income"</li>
        <li>Fill in the date, customer, amount, VAT type</li>
        <li>Attach a slip image (if any)</li>
        <li>Click "Save"</li>
    </ol>
</div>

<h5>2. Create a tax invoice</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>Go to Tax Invoices → click "+ Create New"</li>
        <li>Select the <strong>issuer profile</strong> (our office)</li>
        <li>Fill in the customer name + tax ID + address</li>
        <li>Fill in the amount + VAT rate (normally 7%)</li>
        <li>Check the payment method (cash, transfer, PromptPay)</li>
        <li>If "transfer" is selected — choose a bank account from the profile</li>
        <li>Click "Save & Issue" — the system locks the invoice number + generates a PDF</li>
    </ol>
</div>

<h5>3. Generate a monthly tax report</h5>
<div class="manual-step">
    Go to Tax Reports → select a month → download PP.30 or PND.3/53
</div>

<h5>4. Reconcile the bank</h5>
<div class="manual-step">
    Go to Bank Reconciliation → upload the bank statement → the system matches it against system records automatically
</div>

<h5>5. Close out the month (Monthly Bundle)</h5>
<div class="manual-step">
    Go to Monthly Bundle → select a month → click "Generate" → download a ZIP with all of that month's documents
</div>

<h5>6. Overview and stat cards (click to filter)</h5>
<div class="manual-step">
    The 4 cards: <strong>Income today / this month</strong> = money actually received on that day/month, counted by the date of each payment (a bill part-paid last month and settled this month is split correctly, never double-counted); <strong>Pending amount</strong> = outstanding on unpaid/partly paid bills; <strong>Overdue amount</strong> = outstanding on bills marked overdue. <strong>Click a card</strong> to list exactly the bills behind that number (click again to clear). Income cards show each payment under "Paid" — bold = in the period, faded = another period — and the filtered summary shows "Received in this period", equal to the card. Quotations are never counted.
</div>

<h5>7. Where a bill came from — source badge and filter</h5>
<div class="manual-step">
    Under the employer/project name a badge shows the source, e.g. <code>Workflow › MOU Renewal</code>, <code>Renewal Resolution › Tab X</code>, <code>Manual bill</code>. If the source tab has been deleted the badge is <strong>red</strong> ("tab deleted" + date) — the bill is still real, keep collecting or issue a credit note. The <strong>Source</strong> filter: all / from active tabs / from deleted tabs. A red banner appears when unpaid bills come from deleted tabs.
</div>

<h5>8. Tabs per work menu</h5>
<div class="manual-step">
    <strong>Workflow & Pre-Production</strong>, <strong>Registration</strong>, <strong>Renewal</strong> tabs show total / billed / outstanding per employer; <strong>Manage Finance</strong> opens pricing, billing and payments. <strong>Manual bills</strong> and <strong>Quotations</strong> are separate tabs — quotation history never mixes with real bills.
</div>

<h5>9. Receiving payments (Payment History)</h5>
<div class="manual-step">
    Open the bill → record the <strong>amount</strong>, <strong>date received</strong>, <strong>receiving account</strong> and slip. Several instalments are allowed; the status becomes "partial"/"paid" automatically (credit notes included). With no account selected the system asks for confirmation because the payment will <strong>not</strong> post to any bank balance. Payments with an account are posted to the Ledger on the date received. · <strong>A fully paid bill cannot be deleted</strong> (no delete button) so its payment history is never lost — to correct the amount, issue a <strong>credit note</strong> (section 10); a bill not yet fully paid can still be deleted as before · <strong>Employees already on a per-head bill keep the price of that bill</strong> — editing or deleting a price tier later does not change their price (paid or still owing), on the Individual Collection screen or in documents; someone added to the bill later takes the price at that time; to use a new price, delete the bill (or take the employee off it) and bill again; a tier still at 0 (price not set) is not locked · <strong>Per-head price picked on the installment (2026-11-30):</strong> tiers are only the price options of the tab — "+ Add installment" lists every employee of the job card; pick each one's tier there, or leave "No price yet" and set it later in Payment History → Edit Employees → "Set price" · an installment with people without a price shows a yellow badge, and they are not in the amount yet · total receivable (per-head) = the priced employees on installments · Finance hub: "no price" counts people not on an installment and people on one without a price; "fully billed" = everyone on an installment with a price · existing data keeps its prices · <strong>Tax per installment (2026-11-30):</strong> each installment sets its own VAT / WHT in Payment History ("Tax of this installment") — for its own documents; the tab's settings ("Advance &amp; Tax") are for the Document Center and new installments' starting values · tax affects documents and displayed totals only — <strong>the amount to collect, balance and paid status do not change</strong> · existing installments keep the tab's settings of the update day · a quotation by price tiers / employees: Document Center → Quotation → "Choose price tiers / employees..."
    <br>On each installment: <strong>additional charges</strong> (transport, meals, …) are their own lines on the bill, the printed bill and individual collection · in <strong>Edit Employees</strong>, ticking someone off and pressing Update takes them off the installment (back to "not billed yet") · "Change price tier" and "Add employees" buttons · <strong>the price can change even after money was received</strong>; when more was received than the new total, you choose: keep it as income / refund the customer / use it for another bill of this employer / count it toward others on this bill — details in the Pre-Production manual (finance part)
    <br>The <strong>Record Payment (Quick)</strong> <i class="bi bi-cash-coin"></i> button in the transactions table opens that bill's <strong>Payment History &amp; Details</strong> — the same screen as from the View button, working exactly the same (lump sum / individual, edit employees and prices, documents); closing it refreshes the table
</div>

<h5>9.1 Individual collection (when each employee pays for themselves)</h5>
<div class="manual-step">
    For a bill priced <strong>per head</strong> — when each employee pays their own share, possibly over several partial payments:
    <ol class="mb-0">
        <li>Open the bill → set <strong>Collection Mode: Individual</strong> (instead of lump sum) · the choice made when creating the installment is only a starting point: <strong>it can change until the first payment is collected</strong>; the bill then stays collected that way unless those payments are deleted</li>
        <li>Click <strong>Open Individual Collection</strong> — the top shows the bill amount, collected, remaining and how many people are fully paid · search, and filter All / Still owing / Fully Paid</li>
        <li>Each row is one employee (price, paid, remaining) — type <strong>Received this round</strong>, or press <strong>Full</strong> to fill what they owe · <strong>Fill in full for everyone shown</strong> collects from many at once · more than someone owes is flagged and cannot be saved</li>
        <li>A row whose <strong>Received this round</strong> is filled in <strong>turns green</strong> — you can see at a glance who has been entered (e.g. collecting from a paper list in a different order); display only, nothing is saved until you press save</li>
        <li>At the bottom pick the <strong>Date received</strong> and <strong>account</strong>, then <strong>Save and create Payment</strong> — everyone in the round is saved together and <strong>one Payment</strong> is created for the total, like a lump-sum payment (posted to the ledger on the date received if an account is chosen)</li>
        <li>The Payments are listed on the bill; press the people button to see who paid what · pick the document date, then press <strong>Receipt</strong> or <strong>Tax Invoice</strong> right on that Payment</li>
        <li>Correct or delete a person from that Payment, or from the history button on their row — <strong>the Payment and bill totals follow automatically</strong> · deleting the last person removes that Payment</li>
        <li><strong>Once a receipt or tax invoice is issued for a Payment it is locked and cannot be changed or deleted</strong> (opening the document counts as issuing it) · closed accounting days cannot be changed either</li>
        <li>This never affects other bills' lump-sum payments</li>
    </ol>
</div>

<h5>10. Credit notes</h5>
<div class="manual-step">
    Reduce a bill that has been issued (discount, or writing off the rest): <strong>Credit Notes</strong> → <strong>New</strong> → pick the bill, amount and reason (saved as draft) → <strong>Issue</strong> locks the number and reduces the outstanding amount at once. Issued by mistake → <strong>Void</strong>; drafts can be deleted. Credit notes are included in the monthly bundle.
</div>

<h5>11. Create a manual bill</h5>
<div class="manual-step">
    Choose the <strong>document type</strong> first: <strong>Quotation</strong> (employer optional) or <strong>Invoice</strong> (employer required). You can add <strong>draft employees</strong> (name/nationality/passport/photo without creating a real employee — manual bills only). Quotations can show the <strong>grand total</strong> or unit prices only. Every document carries the configured VAT/WHT note. · <strong>Picking the employer:</strong> just type to search (Thai/English name, employer ID, tax ID, job owner …) — the list narrows as you type — or press the arrow button to open the full A–Z list (scrolling loads more) · arrow keys + Enter also pick · the choice shows as a tag with ✕ to change it (picking doesn't create the bill — press "Create Bill &amp; Continue")
</div>

<h5>12. Monthly report</h5>
<div class="manual-step">
    <strong>Monthly Report</strong> → month/biller → ZIP (CSV + slips + WHT documents). Income is <strong>one row per payment</strong> on the date received — a bill paid over several months appears in each month's report. A bill's WHT is shown once, on its final payment row. Quotations are excluded.
</div>

<h5>13. Employee work expenses and expense claims</h5>
<div class="manual-step">
    <strong>Staff record expenses:</strong> on an employee card in Pre-Production / Workflow / Registration / Renewal press <strong>"Expenses"</strong> → add the items to claim (e.g. change of employer fee 400, insurance 590 — one line each, totalled for you) · <strong>payment channel</strong>: attach the QR code and/or type payee, bank and account number (next time pick "Use one already recorded") · <strong>proof of work</strong> (e.g. a screenshot of the filing), as many files as needed — choose, drop, or click the box and press Ctrl+V to paste a screenshot · any number of times until the card is finished / cancelled · the number on the button = expenses on that card (yellow = some not claimed yet) · saving only records it — no claim yet
    <br><strong>Several people paid through one QR / account (a group):</strong> tick the employees → Manage selected → <strong>"Record expenses (one shared payment channel)"</strong> → items with a default amount (e.g. 1. change of employer fee 400 · 2. insurance 590 · 3. medical certificate) → a <strong>table to tick per person</strong> which items they pay, each amount editable per person ("Tick all / none" per column); totals per person, per item and overall · ONE shared payment channel or <strong>"Not yet — fill in later"</strong> · proof per person · people without an open card in that menu are skipped
    <br><strong>Carry on later:</strong> tick any member → Manage selected → Record expenses → the existing group is offered → <strong>"Open group"</strong> → change items, fill in the QR / account (for everyone), add proof, add the ticked people, or untick "In group" to take someone out · on the employee card a group expense shows "Group #…" with "Open group" (not edited alone) · a member can still add their own separate expenses with the card's "Expenses" button · people already on a claim and that group's channel can no longer change
    <br><strong>Accounting creates the claim:</strong> on the "Expenses waiting to be claimed" tab, tick however many employees it bundles together → press <strong>"Create expense claim"</strong> → a <strong>popup</strong> asks for the <strong>title</strong> right then — what the claim is for (required, e.g. "November travel costs") plus an optional note → press "Create" in the popup → claim no. EC-year-number · whatever is typed in that popup <strong>is</strong> the claim's title directly — it's never guessed from an expense line's own description · the title shows in the claims table, the detail page and on the claim's own PDF, so what a claim is for is clear without opening it · <strong>the title can be edited any time afterwards from the claim page</strong> (pencil icon next to it, type the new title, press "Save" — no need to make a new claim) · expenses on a claim are <strong>locked</strong> — no edit / delete, not on a second claim — but <strong>can be removed from a combined claim one at a time</strong> ("Remove from this claim" under each person's amount on the claim page, shown when the claim has more than one person and isn't paid yet) — the claim's total recalculates immediately and that expense goes back to "awaiting claim", free to join another claim · removing a person from an already-approved claim sends it back to "awaiting approval" (the amount changed, so it needs re-approval) · removing the last person is the same as cancelling the whole claim · not possible once the claim is paid (undo the payment first if needed)
    <br><strong>Financial Hub → "Expense Claims" tab:</strong> totals not claimed / awaiting approval / approved awaiting payment / paid · the claim page groups by <strong>payment channel</strong> (a shared QR once, with the amount to transfer and everyone paid through it) · steps: <strong>awaiting approval → approve</strong> (people allowed to approve claims) <strong>→ record payment</strong> (date, account, slip — with an account picked it is posted to the books as an expense) · a payment can be undone (the book entry is reversed — not for a closed accounting day) · an unpaid claim can be cancelled: its expenses become claimable again
    <br><strong>Payment channel on the claim:</strong> a part "Payment channel not specified yet" has a box "Specify the payment channel now" (QR / account / file) — fill it in or leave it for later · a channel can be changed with "Change the payment channel" (a group's channel applies to everyone in the group) · until the claim is paid
    <br><strong>Expense Claims page:</strong> the <strong>"Expenses waiting to be claimed"</strong> tab lists everyone with expenses recorded but not on a claim (photo, passport, work permit, job, items, channel, proof, date) — search / filter by menu, tick and press "Create expense claim" right there · <strong>edit or delete an item not claimed yet right from this table</strong> — the "Expenses" button at the end of each row (same button as on the job card) opens the edit/delete popup without leaving this page (an item already claimed still can't be changed) · <strong>tick employees here the same way as every other menu:</strong> ticking a row here is the same program-wide employee selection other menus use — once at least one is ticked, the floating toolbar at the bottom gives you <strong>Advanced Edit / Advanced Export / Download Files / Automated PDF</strong> for the employees ticked (no move-between-tabs feature like Workflow has, since this menu has no tabs to move between) · clearing the selection there unticks the rows here too · <strong>"Claims by period"</strong> day / week / month / year: brought forward (approved, unpaid at the start) · made · approved · paid · <strong>carried forward</strong> (approved, unpaid at the end — 0 when cleared every day) · awaiting approval · <strong>now</strong>: approved claims waiting to be paid vs the money in the company's bank accounts (enough or not) and the unpaid claims with days waiting · the Financial Hub overview has a summary card: waiting to be claimed / awaiting approval / approved awaiting payment (oldest days) / paid this month
    <br><strong>Deleting / cancelling expenses not claimed yet (2026-12-04):</strong> every row of "Expenses waiting to be claimed" has a delete button (a group expense: <strong>"Remove from group"</strong>, that person only) · group rows have <strong>"Tick the whole group"</strong> and <strong>"Delete the whole group"</strong> · tick several and press <strong>"Delete selected"</strong> · always asked to confirm first · deleted items leave the waiting list at once (the page refreshes when the popup is closed — before, someone taken out of a group stayed listed until the page was reloaded) · expenses already on a claim are never deleted (the claim number is shown — use "Remove from this claim" first) · who may delete: whoever may record expenses, and finance officers · every deletion is kept in the activity log
    <br><strong>To and from the job card (2026-12-04):</strong> the "Job card" column of the waiting list and of a claim is a link — it opens that card in its menu (Workflow / Pre-Production / Registration / Renewal), on the page holding the card, with the employee highlighted · come back with "Go to Expense Claims" in the card's expense popup, or "Manage selected" → "Open on the Expense Claims page" — this page then shows only what you came with, ticked, with a note on top and <strong>"Show everything waiting"</strong> to see the whole list again
    <br><strong>Searching the claims list:</strong> on the "Expense Claims" tab the search box matches both the <strong>claim number and its title</strong> — can't remember the number, search the title instead · filter by status (awaiting approval / approved awaiting payment / paid / cancelled) and a <strong>date range</strong> — this filter only controls what's shown on screen
    <br><strong>The "Export" popup (PDF / Excel):</strong> press <strong>"Export"</strong> to open a popup where <strong>which statuses to include is ticked separately</strong> (it doesn't follow the on-screen status filter at all) — tick more than one, e.g. "awaiting approval" + "approved awaiting payment" together to combine those two totals, tick only "approved awaiting payment" to see what's actually due, or leave everything unticked for the grand total across every status · whatever search text and date range are currently set on the page (if any) carry over into the export too · the same popup has a <strong>"Day / Week / Month / Year"</strong> dropdown that sets how the Excel summary groups its totals (it has no effect on the PDF) · once set, press <strong>"PDF"</strong> or <strong>"Excel"</strong> inside the popup to download
    <br><strong>The Excel file</strong> has 3 sheets: <strong>"Claims list"</strong> (every claim matching the filter and the ticked statuses — claim no., title, created date, status, approved date, paid date, amount, every column included so the detail is readable without opening the program, with sortable/filterable column headers and a header row that stays visible while scrolling), <strong>"Combined summary"</strong> (one total per period across every ticked status), and <strong>"Summary by status"</strong> (3 separate tables — made, by created date; approved, by approval date; paid, by actual payment date — each counted by its own status's date, never blended, so a claim made in one month but paid the next lands in a different period on each table) · every table is coloured for easier reading — the status cell is tinted to match the status badge seen in the program (yellow = awaiting approval, blue = approved awaiting payment, green = paid, grey = cancelled), rows alternate a light shade to help the eye track across, and every table has full borders · the PDF has the same status colours and row shading, plus an approval-date column it didn't have before
    <br><strong>Proof of payment:</strong> once the claim is approved (or paid), each payment channel on the claim page has two boxes kept as a pair — the <strong>transfer slip / proof of payment</strong> and the <strong>receipt from the payee's system</strong> (several files each) · a group's QR gets one set for everybody · boxes still empty are yellow, and "Proof of payment x/y payment channels" is shown · the claim list flags paid claims with no proof yet · the files follow that channel's QR page in the PDF
    <br><strong>Expenses from Finance:</strong> an installment (Payment History &amp; Details) shows "Work expenses of these employees": total, how many people have some, and per head (a rough cost) · each employee row has an "Expenses ฿…" badge ("Group" for a group expense) — click it for that person's expense details on top · the people lists in the group table, the claim popup and the claim page show a photo, passport no., work permit no. and the work permit type (a small badge under the numbers, e.g. MOU, Other (…)) — the claim PDF prints the type after the WP no. too
    <br><strong>Attaching slips / receipts (the new attach box):</strong> each box shows small pictures of its files (a PDF shows its first page and its page count) · point at a picture = about 6× bigger · click a picture to view the files one by one (&lt; &gt; or the arrow keys, Esc closes) · add files 3 ways: "Add slip / Add receipt" · drag &amp; drop · <strong>click the box and press Ctrl+V</strong> (a screenshot or a copied file) · each file is sent on its own with a progress bar — a file that fails can be sent again ("Try again") without losing the others · no page reload — "Record payment" opens by itself once every channel has its slip · the remove button (bin) sits in the name bar under the picture, always in sight and easy to hit (red when pointed at) — the magnified picture opens beside the small one, never over the remove button, and the name bar does not magnify · you can also remove from the file viewer ("Remove" at the top) · it always asks first · file size as for employee documents — the program sets no limit of its own, the server's limit applies
    <br><strong>Editing employees from the claim page:</strong> under each employee on the claim page there is <strong>"Edit employee / attach documents"</strong> — the same employee edit window as in the Employees menu (every tab, attachments too) opens over the claim, so a receipt per person or a reply document can be attached to each employee straight from one claim, without searching other menus · after saving, the name / document numbers on the claim follow at once, no reload · works in every status (paid too) · only for users allowed to edit employees · if the Employees menu has a password not entered yet, the edit page opens in a new tab to enter it (the claim stays) · a deleted employee shows "Employee deleted" instead of the button
    <br><strong>Back / Done:</strong> <strong>"Back to expense claims"</strong> at the top (dark, easy to see) and <strong>"Done"</strong> + "Back to expense claims" at the end of the page — back to the list with the filters / page you left it on
    <br><strong>PDF / ZIP made in the background:</strong> press PDF or ZIP — the Download Center opens with the progress and downloads it when ready (you can close it and carry on; it stays in the Download Center for 24 hours) · a claim with very many or very large files is split into several PDFs, in order, in a ZIP instead of failing · a file that cannot be opened gets a notice page and is listed in the Download Center
    <br><strong>View the PDF without downloading:</strong> in the claims list (the document icon, before the PDF button) and on the claim page (the <strong>"View PDF"</strong> button) — the combined PDF is made in the background like the PDF button, then <strong>opens straight in the file viewer, nothing is saved to your computer</strong> — for approvers who want to check before approving · the PDF / ZIP download buttons for staff stay as they were · if the claim is so large it has to be split into several files (ZIP), you are told and it goes to the Download Center instead
    <br><strong>Choose the documents in the file:</strong> pressing View PDF / PDF / ZIP opens a window to tick what goes in — <strong>proof-of-work documents</strong> · <strong>QR / payment channels</strong> · <strong>transfer slips / proof of payment</strong> · <strong>receipts from the payee's system</strong> · <strong>signed approval document</strong> — anything not ticked is left out of the file (the summary page is always there) · "Tick all / Untick all" links · Cancel = no file made · your last choice is remembered in this browser · the foot of every page says what was left out ("not included: …") and the summary says "x files attached (not in this file)", so nothing looks lost · QR unticked but slips ticked = the slip pages only, no QR page · the per-person ZIP follows the same ticks
    <br><strong>Documents:</strong> "PDF — everything in one file" = <strong>the new summary</strong> (a header in the brand colour with the logo, claim number and status · cards for the requester / approval and payment / total · everybody by payment channel: each person with their <strong>photo</strong>, name, Thai name, passport / work permit, employer, job, each item with its amount and their total — initials when there is no photo · the grand total, also in words · total per channel · signature lines · page numbers at the foot) → each channel's QR page (with its slips / receipts) → <strong>only people with proof-of-work files</strong>: their details at the top, then the files in the order of the list (the first picture on the same page) — people without files (e.g. paid by a group QR) get no page of their own, the summary already has everything · "ZIP — one PDF per person" = summary + one PDF per person (everyone, with the QR they are paid through)
    <br><strong>Approval and signatures (internal control):</strong> the claim page shows 3 steps — <strong>requested by → approved by → paid by</strong>, with name, date and signature · two ways to approve:
    <ol class="mb-1">
        <li><strong>Approve in the system</strong> — an authorised approver presses "Approve" (their name and signature are recorded) · <strong>the person who made the claim can't approve it</strong> (maker ≠ checker) — even a Super Admin needs someone else</li>
        <li><strong>Record an approval signed on paper</strong> — a finance officer picks who signed (an authorised approver, or types the name / position), the date signed, and <strong>may attach the scan / photo of the signed document as evidence (optional)</strong> · who recorded it is kept · if attached, the document follows the cover page in the PDF</li>
    </ol>
    <strong>PDF:</strong> only the steps done are signed — just made: requester only · approved: + approver · paid: all 3 · signatures come from the "staff record" a Super Admin links to the user account (not linked: the account name is printed) ·
    <strong>changing a payment channel after approval</strong> sends the claim back to awaiting approval (a new payee needs a new approval) ·
    <strong>the payment can be recorded only once every payment channel has its transfer slip</strong> · the period report splits approvals "in the system" / "signed on paper", and the claims list shows how each was approved
    <br><strong>Permissions:</strong> "Record work expenses on job cards" · <strong>"Finance officer: create / pay / cancel claims and record paper approvals"</strong> · <strong>"Authorised approver of expense claims (approves in the system)"</strong> — the last two are ticked per user by a Super Admin (Admin does not get them automatically) · without them there is no Approve button and no way to approve · <strong>Super Admins can approve expense claims by default</strong> (2026-11-30) — another Super Admin can untick "Authorised approver of expense claims" on the user's edit page to take it away from that ID, and tick it again to give it back
    <br><strong>Executive approval inbox (21/12/2026):</strong> people with "Authorised approver of expense claims" see an <strong>"Approval inbox"</strong> button in the top bar of every page with a <strong>red number</strong> of items waiting for them (refreshes every minute · people who cannot approve don't see it) · it lists the pending claims — number, title, employer, work, made by, amount · filter by <strong>type of approval / employer / work</strong> and search by number or title · <strong>"Details"</strong> expands the employees and amounts · <strong>"Open"</strong> goes to the full claim (receipts, slips, proof) · <strong>"Approve"</strong> approves right there (the maker still cannot approve their own claim, so it never shows in their inbox) · approving there is optional — once finance or another approver approves / records a paper approval, or the claim is cancelled, the item <strong>leaves the inbox by itself</strong> · <strong>Number of approvers (Super Admin):</strong> "Approval settings" in the inbox sets how many approvers each type needs (1–3 · default 1 = as before) · with 2–3, a claim becomes approved when that many <strong>different</strong> approvers have approved (a recorded paper approval counts as one) · the claim page and inbox show "approved so far" with names · someone who already approved no longer sees the item while it waits for the next · other approval types can be added to this inbox later
    <br><strong>Accounting box (23/12/2026):</strong> when an authorised approver presses <strong>"Approve" in the system</strong> (all required approvals done) or <strong>records the payment</strong> themselves, the claim <strong>pops into the "Accounting box"</strong> of the assigned accounting staff — nobody has to tell them · <strong>Assigning people:</strong> Super Admin → Manage users → Edit user → tick <strong>"Accounting: get notified of claims approved / paid online by an approver, and mark them done after checking"</strong> per person (Admin and Super Admin don't get it automatically) · however many are assigned, <strong>all see the same items</strong> · top-bar button with a red number (someone who is both approver and accounting sees "Work inbox" with 2 tabs: Waiting for approval / Waiting for accounting) · each item shows who approved and when, whether it is paid and by whom · filter by status (approved, not paid yet / paid), employer, work, and search · after checking press <strong>"Done"</strong> (in the box or on the claim page) → it <strong>leaves the box for everyone</strong> and the claim page shows <strong>"Checked by accounting: name at …"</strong> (also in the activity log) · if someone already pressed it, the system says who · <strong>Not sent to the box:</strong> paper approvals (accounting records those itself) and claims approved / paid by accounting staff themselves · if accounting already pressed Done and the approver pays later → it <strong>comes back</strong> to check the payment · cancelled claims, or claims sent back to pending, leave the box by themselves · claims from before 23/12/2026 are not added
</div>

<h4><i class="bi bi-lightbulb me-2"></i>Tips</h4>

<div class="manual-tip">
    <strong>Search boxes:</strong> every page in the Finance menu (Overview, Workflow, Registration/Renewal Resolution, Manual Bills, Credit Notes, Tax Invoices, WHT Certificates, Ledger, Audit Log) shows matching suggestions instantly as you type part of a name (no need to type the full name) — click a suggestion to filter the list right away
</div>

<div class="manual-tip">
    <strong>Bill numbers and document numbers:</strong> every bill/installment shows as <strong>#job-bill</strong>, e.g. <code>#60-38</code> (job 60, bill 38) — made from the database's running ids, so they <strong>can never repeat</strong>, even when several people create bills at once · <strong>Searching in the Finance hub:</strong> type <code>#60-38</code> or <code>60-38</code> = exactly that bill · <code>#38</code> = bill 38 or all bills of job 38 (no longer 138, 380…) · digits alone without # also search employer codes / tax IDs · the suggestions show the same bill number, and picking one filters to that bill · <strong>Documents from an installment</strong> (invoice, receipt, employee list…) carry the bill number under "No." instead of DRAFT, and the file name ends with it (plus the finance tab's name if the job has several tabs), e.g. <code>…_PROD-60_60-38</code> — so different installments of one job never share a file name · a receipt of one payment = bill number + payment number (<code>#60-38 / P12</code>) · a quotation made from the price tiers ends with the date and time it was made · other document numbers (INV- / CN- / WHT- / EC-) run in sequence with a lock against clashes, and the database refuses duplicates
</div>
<div class="manual-tip">
    <strong>No charge (closing employees without a bill):</strong> for employees stuck as "not billed" who will not be charged in that finance tab — (1) <strong>the company bears it</strong> (a fix / damage; no income, expenses already paid out are the company's cost) or (2) <strong>charged on another bill</strong> (e.g. change of employer + renewal billed together on one job) · <strong>How:</strong> open the job's finance (every menu with the finance button: Pre-Production, Workflow, Registration/Renewal Resolution, the Finance hub) → pick the finance tab → in "Installments & Payments" open the <strong>"No charge"</strong> tab → <strong>"Request no charge"</strong> → tick the employees (only those not on a bill of this tab are listed · each with photo, name, insurance, visa, latest step, passport / work permit numbers and nationality — click the photo to see it large, so you pick the right person) → pick one of the two reasons → <strong>write the reason (required)</strong> · add the other bill's number / a document number and files if you like → send for approval · <strong>Safeguards:</strong> it takes effect only when <strong>another person with the right</strong> approves it (never the requester) · while waiting the employees are held — they can't be put on an installment, but still count as not billed · approval re-checks nobody was billed meanwhile · rejecting / cancelling needs a reason · the requester can withdraw their own request before it is decided · an approved one can be cancelled later (the employees go back to "not billed"); nothing is deleted · every step keeps who / when and is in the Activity Log · <strong>Result:</strong> once approved the employees no longer wait to be billed · employee cards in every menu show a blue badge (no charge) / an hourglass (waiting) · the Finance hub counts jobs closed this way as dealt with (billing filters + "No charge" / "Closed — no charge" badges) · <strong>no 0-baht bill is made; no amount, income, invoice or report changes</strong> · <strong>Finance hub → "No charge" tab:</strong> every request by status (waiting / approved / rejected / cancelled) with the reason, files, who asked / decided and the work expenses recorded for those employees; approve / reject / cancel from there · Right: Super Admins have it; anyone else only when a Super Admin ticks "No charge" on their user edit page
</div>

<div class="manual-tip">
    <strong>VAT 7%:</strong> is Thailand's default rate, rounded to 2 decimal places
</div>

<div class="manual-tip">
    <strong>WHT 3% vs 5%:</strong> 3% = general service fees, 5% = property/personal rental
</div>
<div class="manual-tip">
    <strong>Receipt for a bill that is not fully paid:</strong> the items and totals follow the bill, plus <strong>Paid</strong> and <strong>Balance Due</strong> lines — the large amount and the amount in words are the money actually received (fully paid bills look the same as before). For a receipt of one payment, issue it from that payment.
</div>
<div class="manual-tip">
    <strong>Date on receipts / tax invoices / advance receipts:</strong> set it yourself (back-dating allowed, not later than today) in the "Document date" field of the Receipt / Tax Invoice menus and the instalment selection window — for when the customer paid before the receipt is issued, so it matches the slip · per-payment receipts (each payment's Doc button) default to the payment date and can be changed · invoices and quotations always use today's date
</div>

<div class="manual-warn">
    <strong>An Issued tax invoice cannot be edited:</strong> by law it cannot be changed — it must be voided and a new one issued
</div>

<h4><i class="bi bi-question-circle me-2"></i>Frequently Asked Questions</h4>
<dl>
    <dt>Q: I don't see a bank account option?</dt>
    <dd>A: You must create a bank account in the financial profile first — go to Financial Profiles → select a profile → add an account</dd>

    <dt>Q: Are tax invoice numbers sequential?</dt>
    <dd>A: Yes — the system always continues numbering from the last invoice in the same tax year, with no gaps</dd>

    <dt>Q: Can I delete a tax invoice that was issued by mistake?</dt>
    <dd>A: You can <strong>void</strong> it, but not truly delete it — the invoice number stays in the system to preserve the sequence</dd>
</dl>
