{{-- User Manual: Employment History (Chinese) --}}

<h4><i class="bi bi-person-badge me-2"></i>这个菜单是做什么的?</h4>
<p>
    <strong>"已通知离职的员工"</strong>菜单(原名"雇用历史")列出已<strong>通知离职</strong>的员工 —— 辞职、解雇或合同到期 —— 并显示日期和原因。在职员工请见"员工"菜单。可用于查找以前的员工,并将其<strong>转移</strong>到新雇主。
</p>

<h4><i class="bi bi-person-check me-2"></i>谁可以进入这个菜单?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> <span class="manual-role">Staff</span> —— 拥有完整权限</li>
    <li><span class="manual-role">Caretaker</span> —— 只能看到自己所负责雇主的雇员</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>页面外观</h4>
<ol>
    <li><strong>搜索框</strong> —— 输入雇员或雇主姓名的一部分,系统会立即显示匹配的建议(无需输入完整姓名);点击建议即可立即筛选列表</li>
    <li><strong>两个搜索框</strong> —— 第一个框可输入雇员(姓名/护照/各类编号)、雇主或项目负责人，然后从列表选择：选雇员 = 只显示该人，选雇主 = 只显示该雇主，选负责人 = 该负责人名下的所有雇主(输入后按 Enter = 按输入文字搜索) · 第一个框有内容后第二个框才可用，用于在第一个框的结果中进一步缩小范围，可输入同样类型的内容</li>
    <li><strong>筛选栏</strong> 位于顶部 —— 搜索，按国籍/MOU 类型/粉卡/护照类型筛选</li>
    <li><strong>右上角</strong> —— 导出 CSV 按钮、切换视图(卡片/表格) · 可用右侧按钮选择每页 25 / 50 / 100 名 —— 系统会在该浏览器记住最后的选择(刷新或重新打开后不变，每个菜单分别记忆，首次为 100) · 卡片上的详细信息按 Super Admin 的设置显示(「雇员卡片信息」标签)</li>
    <li><strong>雇员列表</strong> —— 显示所有人，包括在职和非在职(含离职/合同到期)</li>
    <li><strong>批量操作栏</strong>(悬浮于底部) —— 勾选多名雇员后 → 转移雇主 / 导出 / 生成 PDF</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>使用步骤</h4>

<h5>1. 查询历史雇员</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>在"搜索..."框中输入姓名 / 护照号码</li>
        <li>如需要，选择其他筛选条件(国籍 / MOU / 护照)</li>
        <li>点击"筛选" —— 结果同时包含在职与非在职雇员</li>
        <li>点击"清除"以重置筛选条件</li>
    </ol>
</div>

<h5>2. 批量将旧雇员转移至新雇主</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>勾选要转移的雇员(可多选)</li>
        <li>底部会弹出批量操作栏 → 点击"操作(Actions)" → <strong>"转移雇主"</strong></li>
        <li>选择目标雇主 → 确认</li>
        <li>系统会立即将所选雇员全部转移到新雇主</li>
    </ol>
</div>

<h5>3. 导出数据为 CSV / Excel</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>如只需特定数据，请先进行筛选</li>
        <li>点击右上角的"导出 CSV" —— 文件会立即下载</li>
        <li>或使用批量操作栏中的"Advanced Export" —— 可自行选择要导出的列</li>
    </ol>
</div>

<h5>4. 批量自动生成 PDF</h5>
<div class="manual-step">
    勾选多名雇员 → 批量操作栏 → "Automated PDF" → 选择模板 → 系统会为所有人一次性生成 PDF
</div>

<h5>5. 通过 Workflow 入职 / 变更雇主</h5>
<div class="manual-step">
    除了本页的转移按钮,也可以把列表中的员工加入 Workflow 的 <strong>入职 / 变更雇主</strong> 标签页 —— 系统立即转到新雇主并清除离职状态。
    · 若新雇主处的工作在离职前已完成，同样立即转移 · 每晚系统回查仍在本列表、但已在新雇主转换雇主卡片上的员工并自动转移（加入该卡片后又被改到其他雇主的员工除外）
</div>

<h5>6. 批量移动附件(超级管理员)</h5>
<div class="manual-step">
    勾选员工 → <strong>移动附件</strong> → 在附件栏位之间交换 / 移动 / 合并 PDF,仅作用于所选员工。
</div>

<h4><i class="bi bi-lightbulb me-2"></i>使用小贴士</h4>

<div class="manual-tip">
    <strong>与"雇员"菜单的区别:</strong> 普通的雇员菜单只显示在职雇员，
    而本菜单会显示<strong>所有人</strong>，包括已离职/合同到期的雇员 —— 需要查找旧人员或回顾历史记录时使用
</div>

<div class="manual-tip">
    <strong>表格视图 vs 卡片视图:</strong> 表格适合同时比较多人的数据，
    卡片适合逐一查看某个人的详细信息(含照片和标签)
</div>

<div class="manual-warn">
    <strong>转移雇主:</strong> 被转移雇员的 <strong>employer_id 会发生变化</strong>，
    原雇主处尚未完成的"离职通知(notify_out)"工作会<strong>继续保留</strong>，直到有人手动完成或取消(卡片显示「现雇主：…」)
</div>

<h4><i class="bi bi-question-circle me-2"></i>常见问题</h4>
<dl>
    <dt>Q: 为什么看到的雇员数量比预期少?</dt>
    <dd>A: 请检查该用户的权限 —— 如果是 Caretaker 角色，只能看到自己所负责雇主的雇员</dd>

    <dt>Q: 转换雇主后，原雇主的 notify_out 工作仍然存在?</dt>
    <dd>A: 是的 —— 系统不再自动取消。该工作会保留到有人手动完成或取消 · 完成后雇员仍在新雇主处在职，不会再次被标记离职</dd>

    <dt>Q: 已删除(回收站中)的雇员会显示在此菜单中吗?</dt>
    <dd>A: 不会 —— 请前往"回收站"(Central Trash)菜单查看，可以从那里恢复</dd>

    <dt>Q: CSV 导出包含哪些列?</dt>
    <dd>A: 基础列 —— 使用"Advanced Export"可自行选择列(包括 MOU、到期日、状态等)</dd>
</dl>
