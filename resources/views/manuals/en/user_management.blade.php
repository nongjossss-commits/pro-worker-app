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
