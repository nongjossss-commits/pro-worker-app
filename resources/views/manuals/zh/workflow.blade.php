{{-- User Manual: Workflow (Chinese) --}}

<h4><i class="bi bi-diagram-3-fill me-2"></i>这个菜单是做什么的?</h4>
<p>
    <strong>"Workflow"</strong> 菜单是办公室各类流程工作的中枢 ——
    例如向劳工厅申报文件、办理护照、申请签证、核发工作许可证等。
    每项工作都会按照预设的"步骤(Steps)"依次推进
</p>

<h4><i class="bi bi-person-check me-2"></i>谁可以进入这个菜单?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> <span class="manual-role">Staff</span> —— 可以进入</li>
    <li><span class="manual-role">Caretaker</span> —— 可处理日常工作(员工资料、预约),但不能修改工作流程结构或财务数据;获得"更新进度步骤"权限后才能勾选步骤</li>
    <li><span class="manual-role">Employer</span>(客户账号)—— 无法进入此菜单</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>页面外观</h4>
<ol>
    <li><strong>步骤栏</strong> 位于顶部 —— 显示工作需经过的各个步骤 + 每个步骤中的工作数量</li>
    <li><strong>搜索框</strong> —— 输入雇主或雇员姓名的一部分,系统会立即显示匹配的建议(无需输入完整姓名);点击建议即可立即筛选列表 · 可按姓名（泰文/英文）、护照号、工作许可号、身份证号、RA 号、粉卡号和<strong>申请号</strong>搜索 —— 包括 Workflow / Pre-Production 工作卡上以及注册/续期决议卡上的申请号 · 输入时弹出的建议与按「搜索」使用相同规则 · <strong>文字过长被截断（…）</strong>，如较长的雇主名称 —— 将鼠标指向该建议（或用上下箭头键移动到该项），旁边会弹出完整文字，选择前可先确认</li>
    <li><strong>两个搜索框</strong> —— 第一个框可输入雇员(姓名/护照/各类编号)、雇主或项目负责人，然后从列表选择：选雇员 = 只显示该人，选雇主 = 只显示该雇主，选负责人 = 该负责人名下的所有雇主(输入后按 Enter = 按输入文字搜索) · 第一个框有内容后第二个框才可用，用于在第一个框的结果中进一步缩小范围，可输入同样类型的内容 · 在雇主卡片中，搜索词匹配雇主/负责人时显示其全部雇员，匹配雇员时只显示匹配的雇员</li>
    <li><strong>搜索已完成/已取消的雇员：</strong>通常完成超过 24 小时的雇员会移入历史记录，已取消的会被隐藏 —— 但<strong>搜索该雇员</strong>时（选择建议，或输入姓名/号码后按 Enter），雇主卡片也会显示此人：<strong>绿色</strong> +「已完成 —— 因搜索此雇员而显示」（附日期），或<strong>灰色</strong> +「已取消 —— …」· 按雇主名称搜索或未搜索 = 与以前相同</li>
    <li><strong>记分板上的「未开始」数字：</strong>只统计<strong>尚未完成</strong>且未勾选第一步的雇员 —— 已完成的不计入（以前会把从未勾选步骤就已完成的雇员也算进去，数字比筛选后看到的名单多）· 点击即可筛选，名单与数字一致</li>
    <li><strong>记分板上的步骤数字：</strong>统计最新勾选步骤为该步骤的人，包括 24 小时内刚完成的人（绿色卡片仍显示），不包括已移入历史的人 · 点击数字筛选，显示的卡片及卡片内的名单与数字一致</li>
    <li><strong>筛选栏</strong> —— 按步骤、雇主、工作类型筛选</li>
    <li><strong>工作卡片</strong> —— 显示当前所选步骤中的所有工作</li>
    <li><strong>"Auto-apply MOU" 按钮</strong> —— 用于系统自动处理的 MOU 续签工作</li>
    <li><strong>没有进行中雇员的雇主卡片</strong>（全部完成/取消，或<strong>雇员已删除到回收站</strong>）—— 显示为灰色、数量为 0，始终排在最后 · 有进行中雇员的卡片排在前面（按雇主编号）· 已删除的人不计数，从回收站恢复后会自动回来</li>
    <li><strong>使用"管理所选项目"工具后回到原位置：</strong>例如自动生成 PDF、高级编辑 —— 完成（或取消）后回到原页面，之前展开的雇主卡片会重新展开，滚动回原来的位置（页面及卡片内的名单），已选的雇员仍保持勾选，可直接继续工作 · 正常打开菜单仍从顶部开始</li>
    <li><strong>员工卡上的"费用"按钮：</strong>记录办理费用（如更换雇主费、保险），附收款人二维码/账户和工作凭证文件 — 在卡片完成前可多次记录 · "管理所选"栏中有"记录费用（共用付款渠道）"（多人共用一个二维码）和"创建报销单"（会计）— 详见财务手册第 13 节</li>
    <li><strong>卡片上的费用状态：</strong>"费用"按钮按状态计数 — <span class="badge bg-warning text-dark">2</span> 尚未报销 · <span class="badge bg-info text-dark">1</span> 已报销未付 · <span class="badge bg-success">✓1</span> 已付（指向可看金额）· 有未报销时为黄色，全部已付为绿框 · 新增筛选：<strong>尚未报销 / 已报销未付 / 部分已付 / 已全部支付</strong>（1 项已付 + 1 项未报销会同时计入"尚未报销"和"部分已付"）· 费用窗口：按状态的金额、"已全部支付"/"部分已付"提示、每项费用状态清楚、报销单号可在财务中打开（整张单，包括其他人的费用）、已批准/已付的费用显示批准人、付款日期、付款人、账户和付款凭证（凭证/收据）可点击查看 — 财务菜单未用密码解锁时改为显示前往报销单的链接</li>
    <li><strong>报销单快捷入口 / 删除费用（2026-12-04）：</strong>工作卡"费用"弹窗中，尚未报销的费用有 <strong>"前往报销单"</strong> 按钮（组费用为 <strong>"在报销单页面查看该组"</strong>）— 打开报销单页面，只显示该费用 / 整个组，并已勾选，可直接创建报销单 · 也可勾选多名员工 → "管理所选" → <strong>"在报销单页面打开"</strong>（没有待报销费用的人会列出姓名）· 组费用有 <strong>"移出该组"</strong>（删除此人在组内的费用，不会留在待报销列表）, 组窗口有 <strong>"删除整个组"</strong> · 已在报销单上的费用不能删除（需先从报销单移除）· 弹窗标题处有 <strong>"前往工作卡"</strong> 链接，可从任何页面回到此卡</li>
    <li><strong>"办理费用"筛选：</strong>在雇主列表上方 — 全部 / 已记录 / 尚未记录（附数量）— 筛选已展开雇主卡中的员工卡，查看谁还没有记录费用</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>使用步骤</h4>

<h5>1. 查看各步骤中的工作</h5>
<div class="manual-step">
    点击步骤栏中的某个 Step → 仅显示处于该步骤中的工作
</div>

<h5>2. 将工作移至下一步骤</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>打开该工作卡片</li>
        <li>点击 <strong>"继续 / Next Step"</strong> 按钮</li>
        <li>填写新步骤所需的信息(例如收据编号、日期)</li>
        <li>点击"确认" —— 工作将移至新步骤</li>
    </ol>
</div>

<h5>3. 退回上一步骤</h5>
<div class="manual-step">
    如有错误，可使用 <strong>"Send Back"</strong> 按钮将工作退回上一步骤，
    或使用 <strong>"Send Back to Pre-Production"</strong> 将其退回 Production 菜单
</div>

<h5>4. 设置附加字段(Custom Fields)</h5>
<div class="manual-step">
    点击 MOU 卡片上的"Fields"按钮 → 根据步骤需要添加额外信息
    (例如"体检证明编号"、"面试预约日期")
</div>

<h5>5. 自动续签 MOU(Auto-apply)</h5>
<div class="manual-step">
    系统每 24 小时会<strong>自动处理</strong> MOU 续签工作。
    Admin 可在 Super Admin Settings → Workflow 区块中进行设置
</div>

<h5>6. 引进 MOU —— 创建需求卡(Demand Card)</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>打开 <strong>"引进 MOU"</strong> 标签 → 点击 <strong>"Create Job"</strong> 按钮</li>
        <li>选择 Work Type = 引进 MOU</li>
        <li><strong>选择雇主</strong> —— 可输入搜索(泰文名/英文名/代码)，无需滚动查找</li>
        <li><strong>选择引进 MOU 类型</strong>：
            <ul>
                <li><span class="badge bg-success">Return</span> = 雇员已在泰国 → 可立即记录雇员数据</li>
                <li><span class="badge bg-primary">New from Origin</span> = 来自输出国的新人员 → 尚无雇员数据，等待 Demand → 名单</li>
                <li>如尚不确定 → 可留空，系统会显示为 <span class="badge bg-warning text-dark">Pending Classification</span></li>
            </ul>
        </li>
        <li>填写国籍以及需要引进的男女人数</li>
        <li>点击"Create Demand Card"</li>
    </ol>
</div>

<h5>7. 事后更改引进 MOU 类型</h5>
<div class="manual-step">
    在 Workflow "引进 MOU" 标签页面 → 点击卡片上的<strong>彩色标签(Return/New/Pending)</strong> → 选择新类型 → 点击 Save
</div>

<h5>8. "离职通知(Notify Out)"标签 —— 关闭前需填写日期和原因</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>打开 <strong>"离职通知(Notify Out)"</strong> 标签 → 点击 <strong>"+ Add Employee"</strong></li>
        <li>可搜索<strong>系统中的任何雇员</strong>(全局搜索)—— 不受雇主范围限制</li>
        <li>正在进行<strong>续签 / 转换雇主</strong>工作的雇员，仍可加入 notify_out(两者可并行处理)</li>
        <li>已在 notify_out 中的同一雇员 —— <strong>无法重复加入</strong>，直到该流程完成为止</li>
        <li>系统会按雇员<strong>当前所属雇主自动分组</strong>(1 个雇主 = 1 个 order)</li>
    </ol>
</div>

<div class="manual-step">
    <strong>在 notify_out 标签中点击"完成"前:</strong>
    <ol class="mb-0">
        <li>雇员卡片下方会出现<strong>黄色提示条</strong></li>
        <li>填写<strong>离职通知日期</strong>(日期选择器 —— 必填)</li>
        <li>选择<strong>原因</strong>(下拉菜单：离职 / 解雇 / 合同到期 / 转换雇主 / 潜逃回国 / 死亡) —— 或自行输入</li>
        <li>系统会在每次修改时自动保存 → 标签会变为绿色的<strong>"可以完成"</strong></li>
        <li>点击"Finish" → 系统会立即<strong>自动更新 employee.terminated_at + termination_reason + status='resigned'</strong></li>
        <li><strong>如尚未填写离职通知日期</strong> → 无法点击 Finish，系统会提示"请先填写离职通知日期"</li>
    </ol>
</div>

<h5>9. 单卡片 / 多卡片标签页</h5>
<div class="manual-step">
    超级管理员在创建或编辑标签页时选择:<strong>单卡片</strong> —— 每个雇主一直使用同一张卡片,员工加入该卡片(如 入职/变更雇主、离职通知、MOU 续签);<strong>多卡片</strong> —— 每项工作新建一张卡片(如 MOU 引进)。多卡片标签页用 <strong>Finish Job</strong> 按钮完成整张卡片,卡片内尚未完成的员工一并完成;可在 <strong>Completed Jobs</strong> 查看或撤销(24 小时内)。<strong>Cancel</strong> 标记为已取消,<strong>Delete</strong> 删除卡片(可从回收站恢复)。
</div>

<h5>10. 新增 / 重命名 / 删除工作标签页</h5>
<div class="manual-step">
    超级管理员可在 Workflow 仪表板或各标签页管理标签页。系统内置标签页只能重命名。删除自建标签页只是<strong>隐藏</strong> —— 原有工作和财务记录全部保留,并仍显示在财务菜单中(带"标签页已删除"标记)。
</div>

<h5>11. 分组与步骤</h5>
<div class="manual-step">
    <strong>分组:</strong> 点击员工卡片上的分组按钮 → 选择或新建分组;可在分组标签上重命名或删除(删除只清除分组名,员工不受影响);"无分组"可将员工移出分组。<strong>Steps 按钮:</strong> 新增 / 重命名 / 删除 / 拖动排序步骤,即时生效无需刷新(4 个菜单使用同一窗口)。

    <br><strong>重命名分组:</strong> 点击分组标签上的铅笔 → 直接在输入框中修改原名称(删除/添加文字)后保存 —— 该分组的所有人都会改为新名称，不会新建分组。
    <br><strong>在雇主卡片内滚动雇员卡片:</strong> 向下滚动后，框的下边缘中间会出现小按钮 <strong>「↑ 返回顶部」</strong>(不再遮挡卡片的操作员/角落按钮) · 页面的返回顶部按钮变小，右侧按钮位于聊天按钮上方。
    <br><strong>按分组筛选 + 全选:</strong> 点击卡片标题下的分组标签，只显示该分组（可多选）· 筛选时勾选卡片的"全选"，只会选中所筛选分组（以及正在使用的搜索/其他筛选）中的员工，不包括被隐藏的员工 · 预生产、登记决议和续期决议中同样适用
    <br><strong>历史(工作卡片上的时钟按钮):</strong> 员工完成后在卡片中保留 24 小时，然后移入历史弹窗。可按月份查看(默认"所有月份"，最新在前 — 2026/12/21：<strong>同一分组的员工显示在一起</strong>，即使完成日期不同、跨周或跨月 · 分组名旁显示完成日期范围 · 每张卡片下方显示完成日期 · 没有分组的员工按完成日期分组 · 显示最近约 400 人，较早的请用月份/日期筛选或搜索)或按日期范围;可搜索员工(姓名 / 护照 / 申请号 / RA 号)和分组 —— 输入搜索时会在所有月份中查找。<strong>已完成员工保留原分组</strong>:重命名 / 删除 / 更改分组只影响尚未完成的员工，已完成员工可在历史中按原分组名称搜索。
    <br><strong>"已完成工作记录"弹窗:</strong> 几乎全屏打开，以与员工菜单相同的卡片显示员工(不显示步骤)，按团队分组 · 在弹窗中勾选卡片后，底部中间会出现操作栏，用法与普通员工列表相同(下载文件 / 高级导出 / 高级编辑 / 查看已选) · "全选"会勾选弹窗中的所有卡片 · 带有<strong>红色"已申报离职"</strong>或<strong>黄色"现属其他雇主"</strong>标签的卡片表示该员工已不在此雇主处 —— 汇总或下载前请先确认是否包含
</div>

<h5>12. 雇主"全选"</h5>
<div class="manual-step">
    雇主复选框会按当前筛选条件选中该雇主的<strong>全部</strong>员工,即使卡片未展开或分多页。旁边的标记显示选择方式(全部 / 仅已完成 / 仅未完成 / 自定义)。
</div>

<h5>13. 工作核查模式(Job Check Mode)</h5>
<div class="manual-step">
    点击顶部栏的 <strong>工作核查模式</strong> → <strong>开始</strong>:系统记录 4 个菜单中所有员工的状态。照常工作 —— 处于该模式的标签页只能打开 Pre-Production / Workflow / 注册决议 / 续签决议(其他标签页正常使用)。<strong>Pause</strong> 可暂停去做其他工作,<strong>Resume</strong> 以原快照继续。<strong>Finish</strong> 下载两个 Excel:<em>有变动</em> 与 <em>无变动</em>(含照片、申请编号、备注及来源标签页)。记录保留 7 天;忘记结束时系统会在 05:00 自动结束。
</div>

<h5>14. 员工重复检查</h5>
<div class="manual-step">
    新增员工时(添加员工窗口、Excel 导入),系统会将 护照 / 工作证 / 粉卡 / 身份证号 / RA 编号 与现有员工比对,重复时在保存前提示。 · 直接在工作卡片上填写<strong>RA 号码</strong>或<strong>Outsource 登录邮箱</strong>时，保存前同样会提示 —— 其他员工已使用的邮箱无法保存
</div>

<h5>15. 入职 / 变更雇主 —— 已通知离职的员工</h5>
<div class="manual-step">
    将"已通知离职的员工"列表中的员工加入 <strong>入职 / 变更雇主</strong> 标签页时,系统会立即把员工转到新雇主并清除离职状态。 · <strong>原雇主 Workflow 中尚未完成的工作（例如未完成的离职通知）会继续保留，不会消失</strong>，直到有人手动完成或取消 —— 卡片显示「已通知离职」/「现雇主：…」· 之后完成该离职通知工作，员工仍在新雇主处在职（不会再次被标记离职）· 注册决议 / 续期决议：通知离职后员工卡片仍留在原雇主下（不会消失），直到在新雇主下加入「入职 / 变更雇主」，才连同进度移到新雇主的卡片
</div>
<div class="manual-tip">
    <strong>任何顺序都可以（2026/11/19）：</strong>只要以下两点同时成立（无论哪个先发生），雇员会立即转到新雇主（在员工菜单中可于新雇主下找到）——（1）在新雇主未完成的「入职 / 变更雇主」卡片上（Workflow 或 Pre-Production），且（2）已通知离职，或原雇主的「离职通知」标签中有未完成的工作 · 例如先加入变更雇主卡片，之后再在员工菜单通知离职或完成离职通知工作——届时立即转移 · 仍在原雇主处工作且没有离职通知工作的雇员——仍留在原雇主，直到完成变更雇主卡片（与以前相同）<br>
    <strong>先完成转换雇主工作、后办理离职 / 自动回查（2026/11/30）：</strong>若新雇主处的工作已先完成，之后才从原雇主办理离职（在员工菜单点离职，或完成离职工作），员工同样立即转到新雇主，不再滞留在雇佣历史菜单 · 完成仍处于离职状态员工的转换雇主工作 = 立即转移，无需等待 24 小时 · <strong>每晚（02:30）</strong>系统回查仍在原雇主处处于离职状态、但已在新雇主转换雇主卡片上的员工（该员工最新且未取消的工作），自动转到新雇主并记录在操作日志 —— 加入该卡片后又被改到其他雇主的员工<strong>不会</strong>被转移（按操作日志判断），避免把人送回已离开的雇主<br>
    <strong>离职通知工作不会消失：</strong>原雇主的「离职通知」卡片会保留，直到有人完成或取消，并显示橙色标签<strong>「正在变更雇主 —— 入职通知办理于：…」</strong>· 变更雇主卡片显示<strong>「原雇主处的离职通知仍未完成：…」</strong>· 已取消的变更雇主卡片不计
</div>

<h5>16. 跨日期预约搜索</h5>
<div class="manual-step">
    Workflow 仪表盘的预约日历上方有搜索框。输入雇主名称/编号、雇员姓名、护照号或身份证号(至少 2 个字符),系统会弹出窗口显示 Workflow 中<strong>所有日期</strong>内匹配的预约,立即按日期分组显示(仅限 Workflow 内搜索——如需跨所有菜单搜索,请改用顶部栏的预约日历)。清空搜索框即可返回所选日期的视图。
    <br><strong>先点击日期进行筛选(两层筛选):</strong>点击日历上的某一天,将其设为第一层筛选(打开该日的弹窗)——之后再输入搜索,系统只会在<strong>该日期内</strong>搜索。再次点击同一天即取消选择(若未在搜索中会关闭弹窗,若正在搜索则立即恢复为搜索所有日期)。若一开始就没有点击任何日期,搜索行为与之前完全相同,会搜索 Workflow 内所有日期。
</div>

<h5>17. 将员工资料发送到其他标签</h5>
<div class="manual-step">
    当同一批员工需要在 Workflow 的其他标签继续办理时（例如变更雇主完成后要办理社保）—— 无需进入该标签逐个搜索添加
    <ol class="mb-0">
        <li><strong>发送：</strong>勾选员工 → 底部栏 <strong>操作</strong> → <strong>发送资料到其他标签</strong> → 选择目标标签（显示所有现有标签，包括之后新增的）→ <strong>发送</strong> · 当前标签的工作不变</li>
        <li>在目标标签已有未完成工作、或已发送仍在等待的员工<strong>不会重复发送</strong> —— 系统列出名单及原因</li>
        <li><strong>接收：</strong>目标标签名称上会显示橙色数字，并出现「有员工被发送到此标签」提示框（总览页也会提示）→ <strong>打开</strong> → 勾选员工 → <strong>加入卡片</strong></li>
        <li>员工会加入<strong>勾选时所在卡片的雇主</strong>的卡片 · 单卡片标签：加入该雇主的卡片（若没有则自动创建）· 多卡片标签：选择雇主已开放的卡片或<strong>新建卡片</strong> → <strong>确认并加入</strong></li>
        <li>不需要时 → 勾选 → <strong>不需要（从列表移除）</strong> · 所有可管理 Workflow 的人都能看到并接收，一旦接收即对所有人消失</li>
    </ol>
</div>

<h4><i class="bi bi-lightbulb me-2"></i>使用小贴士</h4>

<div class="manual-tip">
    <strong>使用多重筛选:</strong> 可同时选择多个 Step 以查看整体概况
</div>

<div class="manual-tip">
    <strong>业务负责人:</strong> 使用"业务负责人"筛选器，只查看自己负责的工作
</div>
<div class="manual-tip">
    <strong>发送到 LINE 聊天：</strong>将卡片上的 <i class="bi bi-grid-3x2-gap-fill"></i> 按钮拖入聊天，或点击以复制文本 / 卡片图片 / 分享 —— 详见雇员菜单手册第 11 节
</div>
<div class="manual-tip">
    <strong>入职通知 / 更换雇主 —— 自动转移：</strong>此标签中雇员的工作完成 24 小时后，系统会自动将雇员转到该工作的雇主名下（24 小时内仍可恢复工作），并记录在操作日志中 —— 仅适用于最近 7 天内完成的工作
</div>
<div class="manual-tip">
    <strong>经办人（卡片右下角的 <i class="bi bi-person-badge-fill"></i> 按钮）：</strong>选择系统用户，或选择"外部人员（自行输入姓名）"并输入姓名，或选择"无"以清除——在登记、续期（所有标签）、Pre-Production 和 Workflow 中操作相同 · 自行输入的姓名显示"(外部)" · 选择经办人不会改变卡片状态
</div>

<div class="manual-warn">
    <strong>注意:</strong> 移动步骤会影响发送给客户的通知 —— 点击前请务必确认
</div>

<h4><i class="bi bi-question-circle me-2"></i>常见问题</h4>
<dl>
    <dt>Q: 某项工作不见了 —— 在 Workflow 中找不到?</dt>
    <dd>A: 请检查筛选条件 —— 可能处于未选中的 Step 中，请尝试选择"全部"或按雇主名称筛选</dd>

    <dt>Q: 可以新增 Step 吗?</dt>
    <dd>A: 可以 —— 请联系 Admin 通过 Step 设置菜单新增</dd>

    <dt>Q: 可以删除正在使用中的 Step 吗?</dt>
    <dd>A: 不可以 —— 其中的工作会被卡住，需先将其移至其他 Step</dd>

    <dt>Q: 已转换雇主的雇员，其 notify_out 工作仍在标签中?</dt>
    <dd>A: 是的 —— 系统<strong>不再自动取消</strong>。原雇主的 notify_out 工作会保留，直到有人手动完成或取消(卡片显示「现雇主：…」)· 完成后雇员仍在新雇主处在职，不会再次被标记离职</dd>

    <dt>Q: 可以从雇员菜单手动办理 notify_out 吗?</dt>
    <dd>A: 可以 —— 雇员菜单 → "离职通知"按钮 → 填写日期 + 原因(不强制经过 Workflow，如需快速处理可直接在此操作)</dd>
</dl>

<h5>16. 「入职通知 บต.52 / บต.55 / บต.56」标签（第 5 个基础标签）</h5>
<div class="manual-step">
    <ul class="mb-0">
        <li><strong>用途：</strong>承接「入职 / 变更雇主」标签 —— 在该标签中已<strong>完成</strong>的雇员（包括仍在 24 小时倒计时中的）在此继续办理 บต.52 / บต.55 / บต.56 通知 · 标签可改名，不可删除</li>
        <li><strong>添加雇员：</strong>按<strong>「添加雇员」</strong>→ 名单按<strong>新雇主</strong>分组（如雇主 A 3 人、雇主 B 1 人）→ 逐个勾选、按雇主勾选或「全选」→ <strong>「创建工作卡」</strong>= 每个雇主一张卡 · 已添加的人不会重复出现 · 只列出本标签启用后完成的雇员</li>
        <li><strong>每轮新建卡片：</strong>雇主 A 之后又有雇员完成，并通过上方的「添加雇员」添加时，会生成新的卡片，原卡片不受影响</li>
        <li><strong>加入已有卡片：</strong>如想放在同一张卡片（例如上午 3 人，傍晚又完成 2 人），在该雇主卡片标题处点击<strong>「+ 添加」</strong>→ 窗口只显示该雇主尚未在任何卡片中的雇员 → 勾选 →<strong>「加入此卡片」</strong>（仅限未完成的卡片）· 后加入的雇员没有之前已勾选的步骤，卡片的步骤按钮会重新显示为未完成 —— 再点一次该步骤即可让所有人同时获得</li>
        <li><strong>退回列表：</strong>雇员卡片上的<strong>「退回列表」</strong> <i class="bi bi-arrow-return-left"></i> 按钮（代替本标签没有的「返回准备」）= 将雇员移出此卡片，退回「添加雇员」列表 —— 用于选错，或想把同一雇主分成 2 张卡片 ·<strong>不是取消</strong>（不会出现取消记录），雇员资料不变 · 可重新加入原卡片或新卡片 · 卡片历史会记录谁在何时移出/加入</li>
        <li><strong>在雇主卡片上勾选步骤：</strong>卡片标题下方的「步骤（整张卡）」一行 —— 勾选即卡片上<strong>所有</strong>雇员同步该步骤，取消也同时取消 · 雇员卡片上仅显示步骤 · 用 <strong>Steps</strong> 按钮命名/添加步骤（初始没有步骤）</li>
        <li><strong>完成：</strong>按卡片上的 <strong>Finish Job</strong> = 所有人同时完成（24 小时内可撤销）—— 只是结束工作，不更改雇员资料（雇员已在变更雇主标签中转入新雇主）· 取消/删除卡片及「Completed Jobs」与 MOU 导入标签相同</li>
        <li><strong>来自变更雇主标签的团队：</strong>在「入职 / 变更雇主」中设置的团队会随雇员带入 —— 雇员卡片显示紫色「团队（变更雇主）：…」标签 · 雇主卡片标题下方列出该雇主的<strong>所有团队</strong>（汇总本标签中该雇主的所有卡片，已完成或进行中）</li>
        <li><strong>按团队筛选：</strong>点击团队标签 = 显示同一雇主<strong>所有卡片</strong>中该团队的雇员（含已完成卡片），来自其他卡片的雇员带「来自其他卡片：…」· 除非勾选多个团队，否则不会混入其他团队 · 取消筛选 = 恢复为该卡片自己的雇员</li>
        <li>搜索、筛选和状态标签与其他标签相同</li>
    </ul>
</div>

<div class="manual-tip">
    <strong>员工卡片上的信息:</strong> 姓名下方最多显示 6 项详细信息 —— 与员工菜单卡片相同(Super Admin 可在 Super Admin 设置 →「雇员卡片信息」中选择和排序)· 国籍始终显示 · 每项都有<strong>复制按钮</strong> <i class="bi bi-copy"></i> —— 点一下即可复制，无需选中文字 · 编辑员工后卡片立即更新
</div>

<div class="manual-tip">
    <strong>工作卡片上的信息面板:</strong> 预约 · Outsource 登录(邮箱 / 代码)· RA 号 · 申请号 · 工人参考号 · 备注 集中在卡片中间的一个框内，标题和字段样式统一(宽屏 3 列，中屏 2 列，手机 1 列)· 铅笔 / 复制按钮和预约完成开关照常使用 · 每个字段只显示一行 —— 过长的文字(如预约地点、备注)以 … 省略，<strong>鼠标悬停即可看到全文</strong>,卡片不会变高(点铅笔编辑时仍可看到全文) · 修改预约日期:直接连续输入数字，如 <code>090620261430</code> → 09/06/2026 14:30(无需输入 "/" 和 ":")
</div>

<div class="manual-tip">
    <strong>工作卡片颜色:</strong> 左侧色条和光晕表示状态 —— 琥珀色 = 进行中，绿色 = 已完成，灰色 = 已取消，青色 = 预生产 · 鼠标悬停时卡片上浮并带彩色阴影
</div>
