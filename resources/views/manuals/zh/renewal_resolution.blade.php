{{-- User Manual: Renewal Resolution (Chinese) --}}

<h4><i class="bi bi-arrow-clockwise me-2"></i>这个菜单是做什么的?</h4>
<p>
    <strong>"续签决议(Renewal Resolution)"</strong> 菜单用于管理关于
    <strong>续签</strong>已到期外籍劳工证件的<strong>内阁决议</strong>，
    例如续签工作许可证(Work Permit)、续签签证(Visa)、续签 MOU
</p>
<p>
    与<strong>登记决议(Registration Resolution)</strong>类似 —— 但侧重于为已在系统中的雇员续签，而非新登记
</p>

<h4><i class="bi bi-person-check me-2"></i>谁可以进入这个菜单?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> <span class="manual-role">Staff</span> —— 可以进入</li>
    <li><span class="manual-role">Caretaker</span> —— 可处理日常工作(员工资料、预约),但不能修改工作流程结构或财务数据;获得"更新进度步骤"权限后才能勾选步骤</li>
    <li><span class="manual-role">Employer</span>(客户账号)—— 无法进入此菜单</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>页面外观</h4>
<ol>
    <li><strong>续签决议标签栏</strong> —— 每个标签代表一轮续签决议(例如"2024 年续签第 1 轮")</li>
    <li><strong>搜索框</strong> —— 输入雇主或雇员姓名的一部分,系统会立即显示匹配的建议(无需输入完整姓名);点击建议即可立即筛选列表 · 可按姓名（泰文/英文）、护照号、工作许可号、身份证号、RA 号、粉卡号和<strong>申请号</strong>搜索 —— 包括 Workflow / Pre-Production 工作卡上以及注册/续期决议卡上的申请号 · 输入时弹出的建议与按「搜索」使用相同规则</li>
    <li><strong>两个搜索框</strong> —— 第一个框可输入雇员(姓名/护照/各类编号)、雇主或项目负责人，然后从列表选择：选雇员 = 只显示该人，选雇主 = 只显示该雇主，选负责人 = 该负责人名下的所有雇主(输入后按 Enter = 按输入文字搜索) · 第一个框有内容后第二个框才可用，用于在第一个框的结果中进一步缩小范围，可输入同样类型的内容 · 在雇主卡片中，搜索词匹配雇主/负责人时显示其全部雇员，匹配雇员时只显示匹配的雇员</li>
    <li><strong>雇主 + 雇员卡片</strong> —— 与登记决议使用相同机制</li>
    <li><strong>进度筛选</strong> —— visa-only、work-permit-only、both</li>
    <li><strong>使用"管理所选项目"工具后回到原位置：</strong>例如自动生成 PDF、高级编辑 —— 完成（或取消）后回到原页面，之前展开的雇主卡片会重新展开，滚动回原来的位置（页面及卡片内的名单），已选的雇员仍保持勾选，可直接继续工作 · 正常打开菜单仍从顶部开始</li>
    <li><strong>员工卡上的"费用"按钮：</strong>记录办理费用（如更换雇主费、保险），附收款人二维码/账户和工作凭证文件 — 在卡片完成前可多次记录 · "管理所选"栏中有"记录费用（共用付款渠道）"（多人共用一个二维码）和"创建报销单"（会计）— 详见财务手册第 13 节</li>
    <li><strong>卡片上的费用状态：</strong>"费用"按钮按状态计数 — <span class="badge bg-warning text-dark">2</span> 尚未报销 · <span class="badge bg-info text-dark">1</span> 已报销未付 · <span class="badge bg-success">✓1</span> 已付（指向可看金额）· 有未报销时为黄色，全部已付为绿框 · 新增筛选：<strong>尚未报销 / 已报销未付 / 部分已付 / 已全部支付</strong>（1 项已付 + 1 项未报销会同时计入"尚未报销"和"部分已付"）· 费用窗口：按状态的金额、"已全部支付"/"部分已付"提示、每项费用状态清楚、报销单号可在财务中打开（整张单，包括其他人的费用）、已批准/已付的费用显示批准人、付款日期、付款人、账户和付款凭证（凭证/收据）可点击查看 — 财务菜单未用密码解锁时改为显示前往报销单的链接</li>
    <li><strong>报销单快捷入口 / 删除费用（2026-12-04）：</strong>工作卡"费用"弹窗中，尚未报销的费用有 <strong>"前往报销单"</strong> 按钮（组费用为 <strong>"在报销单页面查看该组"</strong>）— 打开报销单页面，只显示该费用 / 整个组，并已勾选，可直接创建报销单 · 也可勾选多名员工 → "管理所选" → <strong>"在报销单页面打开"</strong>（没有待报销费用的人会列出姓名）· 组费用有 <strong>"移出该组"</strong>（删除此人在组内的费用，不会留在待报销列表）, 组窗口有 <strong>"删除整个组"</strong> · 已在报销单上的费用不能删除（需先从报销单移除）· 弹窗标题处有 <strong>"前往工作卡"</strong> 链接，可从任何页面回到此卡</li>
    <li><strong>"办理费用"筛选：</strong>在雇主列表上方 — 全部 / 已记录 / 尚未记录（附数量）— 筛选已展开雇主卡中的员工卡，查看谁还没有记录费用</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>使用步骤</h4>

<h5>1. 选择续签决议</h5>
<div class="manual-step">
    点击所需的续签决议标签
</div>

<h5>2. 将雇员加入决议</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>打开雇主卡片</li>
        <li>点击"加入雇员到决议"</li>
        <li>选择<strong>即将到期</strong>的雇员(系统会自动高亮显示)</li>
        <li>点击"确认"</li>
    </ol>
</div>

<h5>3. 查看整体进度</h5>
<div class="manual-step">
    顶部摘要卡片显示：该决议中的雇员总数、已完成数、剩余数
</div>

<h5>4. 进度更新</h5>
<div class="manual-step">
    不再每 24 小时自动从 Workflow 拉取结果 —— 由用户按颜色系统勾选每位员工的进度。<strong>Auto Settings</strong> 会在员工标记完成 24 小时后自动更新到期日期。
</div>

<h5>5. Auto Settings —— 按标签单独设置(Per-tab)</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>打开所需的决议标签 → 点击右上角的 <strong>"Auto Settings"</strong> 按钮</li>
        <li>弹窗标题会显示<strong>标签名称</strong>(例如"31/03/2026")，并提示该设置仅适用于此标签</li>
        <li>填写：
            <ul>
                <li><strong>Auto Work Permit Expiry Date</strong> —— 目标工作许可证到期日</li>
                <li><strong>Auto Visa Expiry Date</strong> —— 目标签证到期日</li>
                <li><strong>Auto MOU Group</strong> —— 目标 MOU 组别</li>
            </ul>
        </li>
        <li>点击 Save → 仅适用于<strong>此标签</strong>，不影响其他标签</li>
        <li>每个标签都有各自独立的 Auto Settings —— 31/03/2026 标签中的雇员会根据该标签的设置来评估颜色/进度，与其他标签无关</li>
    </ol>
</div>

<h5>6. 雇员进度颜色系统</h5>
<div class="manual-step">
    每张卡片上的雇员会根据 Auto Settings 显示相应的进度颜色：
    <ul class="mb-0">
        <li>⚪ <strong>none</strong> = 尚未续签</li>
        <li>🟦 <strong>visa_only</strong> = 已续签签证(等待工作许可证)</li>
        <li>🟧 <strong>work_permit_only</strong> = 已续签工作许可证(等待签证)</li>
        <li>🟩 <strong>both</strong> = 全部续签完成，可关闭</li>
        <li>✅ <strong>completed</strong> = 已完成关闭</li>
    </ul>
</div>

<h5>7. 自动拉取雇员进入菜单</h5>
<div class="manual-step">
    工作许可证或签证到期日与某标签的 Auto Settings 相符的雇员，会在日期更新时<strong>立即被自动拉入该标签</strong>
    <br>
    <strong>"仅新增(add-only)"机制:</strong> 已在菜单中的雇员，在日期更新时<strong>不会被移除</strong> —— 只会根据进度更改颜色(只有手动点击完成/取消才会将其移出菜单)
</div>

<h5>8. 选择已完成的员工与三种全选方式</h5>
<div class="manual-step">
    已完成员工的复选框在 24 小时撤销期内隐藏,过后员工移入历史 —— 点击 <strong>已保存到数据库</strong> 卡片可列出并选择所有已完成员工。对同时有已完成和未完成员工的雇主点击全选时,系统会询问:<strong>全部 / 仅已完成 / 仅未完成</strong>(用于导出、批量编辑、下载)。
</div>

<h5>9. 分组</h5>
<div class="manual-step">
    点击员工卡片上的 <strong>分组</strong> → 选择或新建分组(如"第 1 批")。分组按决议标签页和雇主分开;重命名/删除即时生效,无需刷新。
    <br><strong>已完成员工保留原分组:</strong> 重命名 / 删除分组或更改分组只影响尚未完成的员工 —— 已完成的员工留在原分组，并可在历史中按原分组名称搜索。
    <br><strong>历史(雇主卡片上的时钟按钮):</strong> 员工完成后在列表中保留 24 小时，然后移入该雇主的 <strong>已完成工作记录</strong> 弹窗。可按月份查看(默认"所有月份"，最新在前 — 2026/12/21：<strong>同一分组的员工显示在一起</strong>，即使完成日期不同、跨周或跨月 · 分组名旁显示完成日期范围 · 每张卡片下方显示完成日期 · 没有分组的员工按完成日期分组 · 显示最近约 400 人，较早的请用月份/日期筛选或搜索)或按日期范围;可搜索员工(姓名 / 护照 / 申请号 / RA 号)和分组 —— 输入搜索时会在所有月份中查找。在系统开始记录日期之前完成的员工位于"无日期(旧记录)"。如需选择已完成员工进行导出 / 下载，请点击 <strong>已保存到数据库</strong> 卡片，其中仍列出所有已完成员工。 · <strong>记分板上的步骤数字 /「已取消」：</strong>只统计仍在列表中的人（已移入历史的不计）· 点击数字后只显示列表中有符合条件人员的雇主卡片 —— 不再混入空卡片。
    <br><strong>"已完成工作记录"弹窗:</strong> 几乎全屏打开，以与员工菜单相同的卡片显示员工(不显示步骤)，按团队分组 · 在弹窗中勾选卡片后，底部中间会出现操作栏，用法与普通员工列表相同(下载文件 / 高级导出 / 高级编辑 / 查看已选) · "全选"会勾选弹窗中的所有卡片 · 带有<strong>红色"已申报离职"</strong>或<strong>黄色"现属其他雇主"</strong>标签的卡片表示该员工已不在此雇主处 —— 汇总或下载前请先确认是否包含
</div>

<h5>10. 预约与申请编号按标签页分开</h5>
<div class="manual-step">
    预约日期/地点和申请编号<strong>按决议标签页</strong>保存 —— 在一个标签页设置不会出现在其他标签页或菜单。
    <br><strong>跨日期预约搜索：</strong>该标签页的"仪表盘与预约"页面在日历旁有搜索框。输入雇主名称/编号、雇员姓名、护照号或 RA 编号（至少 2 个字符），系统会搜索此标签页内<strong>所有日期</strong>中匹配的预约，立即按日期分组显示结果（仅限此标签页内搜索——如需跨所有菜单搜索，请改用顶部栏的预约日历）。清空搜索框即可返回所选日期的视图。
    <br><strong>先点击日期进行筛选（两层筛选）：</strong>点击日历上的某一天，将其设为第一层筛选——之后再输入搜索，系统只会在<strong>该日期内</strong>搜索。再次点击同一天即取消选择，回到"未选择日期"状态（若此时正在搜索，会立即恢复为搜索该标签页内的所有日期）。若一开始就没有点击任何日期，搜索行为与之前完全相同。
    <br><strong>预约列表不再把页面往下推：</strong>结果面板（日历下方）具有固定高度——预约卡片较多时会<strong>在该面板内部</strong>滚动，与本系统其他列表面板的做法一致。
</div>

<h5>11. 标签页提示标记开关(超级管理员)</h5>
<div class="manual-step">
    位于标签页编辑按钮旁 —— 用于提前准备但尚未启用的标签页:员工照常处理,但卡片上的"属于决议组…"标记和通知标记会隐藏,避免与当前轮次混淆。
</div>

<h5>12. 批量移动附件(超级管理员)</h5>
<div class="manual-step">
    勾选员工 → <strong>移动附件</strong> → 交换 / 移动并删除来源 / <strong>合并到 B</strong>(合并两个 PDF)。只作用于所选员工;可授予特定 Admin/Staff。
</div>

<h5>13. 删除已开账单的标签页</h5>
<div class="manual-step">
    删除标签页会先隐藏 7 天(可恢复),之后永久删除。<strong>已开账单</strong>的工作不会被删除 —— 账单和收款记录仍保留,可在财务菜单继续收款或开具贷项通知单(红色"标签页已删除"标记)。
</div>

<h5>14. 来自注册决议的员工(双重显示)</h5>
<div class="manual-step">
    仍在注册决议中的员工,若签证/工作证到期日与本续签标签页的目标日期相同,也会在此显示并带有 <strong>"From Registration Resolution"</strong> 标记 —— 可自由勾选/完成/取消/恢复,不影响其在注册决议中的状态(此类卡片隐藏删除按钮)。
</div>

<h5>15. 三种方式添加员工</h5>
<div class="manual-step">
    <strong>添加员工</strong>提供:<strong>选择现有员工</strong>(按姓名 / 护照 / RA 编号 / 工作证 / 身份证号 / 员工编号搜索)、<strong>新建</strong>(带重复提示)、<strong>从 Excel 导入</strong>。添加的员工只加入当前标签页,各标签页互相独立。 · 直接在工作卡片上填写<strong>RA 号码</strong>或<strong>Outsource 登录邮箱</strong>时，保存前同样会提示 —— 其他员工已使用的邮箱无法保存
</div>

<h5>16. 已通知离职的员工</h5>
<div class="manual-step">
    已从雇主处通知离职(尚未转到新雇主)的员工,不再出现在原雇主的续签标签页中。
</div>

<h4><i class="bi bi-lightbulb me-2"></i>使用小贴士</h4>

<div class="manual-tip">
    <strong>建议在到期前 60 天开始续签:</strong> 系统会在 Notifications 菜单和 Incomplete Data 菜单中
    高亮显示即将到期的雇员
</div>

<div class="manual-tip">
    <strong>登记决议 vs 续签决议:</strong> 登记 = 新雇员进入系统，续签 = 现有雇员即将到期
</div>
<div class="manual-tip">
    <strong>发送到 LINE 聊天：</strong>将卡片上的 <i class="bi bi-grid-3x2-gap-fill"></i> 按钮拖入聊天，或点击以复制文本 / 卡片图片 / 分享 —— 详见雇员菜单手册第 11 节
</div>
<div class="manual-tip">
    <strong>经办人（卡片右下角的 <i class="bi bi-person-badge-fill"></i> 按钮）：</strong>选择系统用户，或选择"外部人员（自行输入姓名）"并输入姓名，或选择"无"以清除——在登记、续期（所有标签）、Pre-Production 和 Workflow 中操作相同 · 自行输入的姓名显示"(外部)" · 选择经办人不会改变卡片状态
</div>

<h4><i class="bi bi-question-circle me-2"></i>常见问题</h4>
<dl>
    <dt>Q: 雇员已经过期了，还能续签吗?</dt>
    <dd>A: 取决于该决议的条件 —— 部分决议允许追溯续签，请先查阅相关部级法规</dd>

    <dt>Q: 为什么无法为该雇员续签?</dt>
    <dd>A: 请检查该雇员状态是否为"在职"(而非离职/合同到期)</dd>
</dl>

<div class="manual-tip">
    <strong>员工卡片上的信息:</strong> 姓名下方最多显示 6 项详细信息 —— 与员工菜单卡片相同(Super Admin 可在 Super Admin 设置 →「雇员卡片信息」中选择和排序)· 国籍始终显示 · 每项都有<strong>复制按钮</strong> <i class="bi bi-copy"></i> —— 点一下即可复制，无需选中文字 · 编辑员工后卡片立即更新
</div>

<div class="manual-tip">
    <strong>工作卡片颜色:</strong> 左侧色条和光晕随续期进度显示 —— 深蓝 = 两项都已续(可完成),紫色 = 签证已续，琥珀色 = 工作证已续，绿色 = 已完成，灰色 = 已取消(卡片背景色保持不变)· 鼠标悬停时卡片上浮并带彩色阴影
</div>
