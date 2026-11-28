{{-- User Manual: Finance (Chinese) --}}

<h4><i class="bi bi-cash-coin me-2"></i>这个菜单是做什么的?</h4>
<p>
    <strong>"财务(Finance)"</strong> 菜单是办公室的会计/财务核心中枢 ——
    包括账簿(Ledger)、税务发票(Tax Invoice)、预扣税(WHT)开具、
    税务报表(ภ.พ.30、ภ.ง.ด.3/53)、银行对账(Bank Reconciliation)以及操作日志(Audit Log)
</p>

<h4><i class="bi bi-person-check me-2"></i>谁可以进入这个菜单?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> —— 拥有完整权限</li>
    <li><span class="manual-role">Staff</span> —— 部分权限(取决于 <code>manage-finance</code> 权限)</li>
    <li><span class="manual-role">Caretaker</span> <span class="manual-role">Employer</span> —— 无权限</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>财务菜单各部分</h4>
<ol>
    <li><strong>账簿(Ledger)</strong> —— 记录所有收入-支出，按日期分类</li>
    <li><strong>税务发票(Tax Invoices)</strong> —— 创建/查看/打印税务发票 + 付款方式</li>
    <li><strong>预扣税(WHT)</strong> —— 记录收到的 3%/5% 预扣税 + 开具文件</li>
    <li><strong>税务报表(Tax Reports)</strong> —— ภ.พ.30 + ภ.ง.ด.3/53 —— 每月汇总用于报税</li>
    <li><strong>银行对账(Bank Reconciliation)</strong> —— 对账银行账户余额与系统记录</li>
    <li><strong>操作日志(Audit Log)</strong> —— 查看所有财务数据的修改历史</li>
    <li><strong>月度打包(Monthly Bundle)</strong> —— 下载月末结账文件的 ZIP 压缩包</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>常见操作步骤</h4>

<h5>1. 记录新的收入</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>进入账簿(Ledger) → 点击"+ 记录项目"</li>
        <li>选择"收入"</li>
        <li>填写日期、客户、金额、增值税类型</li>
        <li>如有，附上单据图片</li>
        <li>点击"保存"</li>
    </ol>
</div>

<h5>2. 创建税务发票</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>进入税务发票(Tax Invoices) → 点击"+ 新建"</li>
        <li>选择<strong>开票方档案</strong>(我们公司)</li>
        <li>填写客户名称 + 纳税人识别号 + 地址</li>
        <li>填写金额 + 增值税率(通常为 7%)</li>
        <li>勾选付款方式(现金、转账、PromptPay)</li>
        <li>如选择"转账" —— 从档案中选择银行账户</li>
        <li>点击"保存并开具" —— 系统会锁定发票号码 + 生成 PDF</li>
    </ol>
</div>

<h5>3. 生成每月税务报表</h5>
<div class="manual-step">
    进入税务报表(Tax Reports) → 选择月份 → 下载 ภ.พ.30 或 ภ.ง.ด.3/53
</div>

<h5>4. 银行对账</h5>
<div class="manual-step">
    进入银行对账(Bank Reconciliation) → 上传银行对账单 → 系统会自动与系统记录进行匹配
</div>

<h5>5. 月末结账(Monthly Bundle)</h5>
<div class="manual-step">
    进入月度打包(Monthly Bundle) → 选择月份 → 点击"生成" → 下载包含当月所有文件的 ZIP 压缩包
</div>

<h5>6. 总览与统计卡片(点击即可筛选)</h5>
<div class="manual-step">
    4 张卡片:<strong>今日 / 本月收入</strong> = 当日/当月实际收到的钱,按每笔收款日期计算(上月部分付款、本月付清的账单会正确分到两个月,不重复计算);<strong>待处理金额</strong> = 未付或部分付款账单的未结金额;<strong>逾期金额</strong> = 标记为逾期账单的未结金额。<strong>点击卡片</strong>只显示构成该数字的账单(再点一次取消)。收入卡片会在"已付"栏下列出每笔收款 —— 粗体 = 本期,淡色 = 其他期间;筛选汇总显示的"本期收款"与卡片数字一致。报价单不计入。
</div>

<h5>7. 账单来源 —— 来源标记与筛选</h5>
<div class="manual-step">
    雇主/项目名称下方显示来源标记,如 <code>Workflow › MOU 续签</code>、<code>续签决议 › 标签页 X</code>、<code>手动账单</code>。来源标签页已删除时标记为<strong>红色</strong>("标签页已删除" + 日期)—— 账单仍然有效,可继续收款或开具贷项通知单。<strong>来源</strong>筛选:全部 / 来自使用中的标签页 / 来自已删除的标签页。有来自已删除标签页的未付账单时会显示红色提示条。
</div>

<h5>8. 按工作菜单分的标签页</h5>
<div class="manual-step">
    <strong>Workflow 与 Pre-Production</strong>、<strong>注册决议</strong>、<strong>续签决议</strong> 标签页显示每个雇主的总额 / 已开账单 / 未结;<strong>管理财务</strong>可设置价格、开账单和收款。<strong>手动账单</strong>与<strong>报价单</strong>是独立标签页 —— 报价单记录不会与真实账单混在一起。
</div>

<h5>9. 收款(Payment History)</h5>
<div class="manual-step">
    打开账单 → 填写<strong>金额</strong>、<strong>收款日期</strong>、<strong>收款账户</strong>并附上凭证。可分多期收款,状态自动变为"部分付款"/"已付"(包括贷项通知单)。未选账户时系统会先确认,因为这笔款<strong>不会</strong>计入任何银行余额。选择了账户的收款会按收款日期记入账簿(Ledger)。 · <strong>已全额付款的账单不能删除</strong>(没有删除按钮),以免收款记录丢失 —— 如需更正金额,请开具<strong>贷项通知单</strong>(第 10 节);尚未付清的账单仍可照常删除 · <strong>已在按人头计价账单中的员工,保持开账单时的价格</strong> —— 之后修改或删除价格档位,不会改变该账单中员工的价格(已付清或仍欠款均如此),个人收款页面和单据都一样;之后加入账单的人按加入时的价格;如要使用新价格,请删除账单(或将员工移出账单)后重新开账单;价格仍为 0(未设定)的档位不会被锁定
    <br>每期账单：<strong>额外费用</strong>（车费、餐费等）在账单、打印账单和个人收款中均为单独一行 · 在 <strong>Edit Employees</strong> 中取消勾选并按 Update = 将该雇员移出本期（恢复为尚未开账单）· "更改价格档"和"添加雇员"按钮 · <strong>已收款后仍可修改价格</strong>；已收款超过新总额时，可选择：计入收入 / 退款给客户 / 用于该雇主的其他账单 / 计入本账单其他人 —— 详见 Pre-Production 手册（财务部分）
    <br>交易表中的<strong>记录付款（快速）</strong> <i class="bi bi-cash-coin"></i> 按钮会打开该账单的 <strong>Payment History &amp; Details</strong> —— 与"查看"按钮打开的是同一页面，功能完全相同（一次性/个人收款、编辑雇员和价格、开具文件）；关闭后表格自动更新
</div>

<h5>9.1 个人收款(每位员工自行付款时)</h5>
<div class="manual-step">
    适用于<strong>按人头定价</strong>的账单——每位员工自行支付自己的份额,且可能分多次付清:
    <ol class="mb-0">
        <li>打开账单 → 将<strong>收款方式</strong>设为<strong>个人</strong> · 创建分期时的选择只是初始值，<strong>在首次收款前可更改</strong>；之后账单保持该方式，除非删除这些付款</li>
        <li>点击<strong>打开个人收款</strong> —— 顶部显示账单金额、已收、剩余和已付清人数 · 可搜索并按 全部 / 尚欠款 / 已付清 筛选</li>
        <li>每行一位员工（价格、已付、剩余）—— 直接填写<strong>本轮收款</strong>，或点<strong>全额</strong>填入欠款 · <strong>为所显示的人员填满金额</strong>可一次收多人 · 超过欠款会提示且无法保存</li>
        <li>已填写<strong>本次收款</strong>的行<strong>会变成绿色</strong> —— 一眼就能看出谁已录入(例如按顺序不同的纸质名单收款时);仅为显示,按保存后才会保存</li>
        <li>在底部选择<strong>收款日期</strong>和<strong>账户</strong>，点击<strong>保存并生成付款</strong> —— 本轮所有人同时保存，并按合计生成<strong>一笔付款</strong>，与总额收款相同（选了账户则按收款日期记账）</li>
        <li>付款记录显示在账单上，点人数按钮查看谁付了多少 · 选择单据日期后，直接点击该付款上的<strong>收据</strong>或<strong>税务发票</strong></li>
        <li>可在该付款或员工行的历史按钮中修改或删除个人金额 —— <strong>付款和账单合计自动随之变化</strong> · 删除最后一人时该付款也会消失</li>
        <li><strong>付款开具收据或税务发票后即锁定，不可修改或删除</strong>（打开单据也算已开具）· 已结账的日期同样不可修改</li>
        <li>不影响其他账单的总额收款方式</li>
    </ol>
</div>

<h5>10. 贷项通知单(Credit Note)</h5>
<div class="manual-step">
    用于减少已开出账单的金额(折扣或放弃剩余款项):<strong>贷项通知单</strong> → <strong>新建</strong> → 选择账单、金额和原因(保存为草稿)→ <strong>开具</strong>锁定单号并立即减少未结金额。开错 → <strong>作废</strong>;草稿可删除。贷项通知单会包含在月度汇总中。
</div>

<h5>11. 手动创建账单</h5>
<div class="manual-step">
    先选择<strong>单据类型</strong>:<strong>报价单</strong>(雇主可不选)或<strong>发票</strong>(必须选雇主)。可加入<strong>草稿员工</strong>(填写姓名/国籍/护照/照片,不创建真实员工资料 —— 仅限手动账单)。报价单可选择显示<strong>总额</strong>或只显示单价。所有单据都会附上系统设定的增值税/预扣税说明。 · <strong>选择雇主:</strong> 直接输入搜索(泰文/英文名称、雇主编号、税号、业主等)—— 边输入边缩小列表 —— 或点箭头按钮打开按字母排序的完整列表(向下滚动自动加载更多)· 也可用上下键 + Enter 选择 · 选中后显示为带 ✕ 的标签以便更换(选择雇主不会创建账单 —— 请点"创建账单并继续")
</div>

<h5>12. 月度报告</h5>
<div class="manual-step">
    <strong>月度报告</strong> → 选择月份/开票方 → 下载 ZIP(CSV + 凭证 + 预扣税文件)。收入<strong>每笔收款一行</strong>,按实际收款日期 —— 跨多个月付款的账单会出现在各月报告中。账单的预扣税只在最后一期收款行显示一次。不包括报价单。
</div>

<h5>13. 员工办理费用与费用报销单</h5>
<div class="manual-step">
    <strong>经办人员记录费用：</strong>在 Pre-Production / Workflow / 登记决议 / 续期决议的员工卡上点击 <strong>"费用"</strong> → 填写报销项目（如更换雇主费 400、保险 590 — 每项一行，系统自动合计）· <strong>付款渠道</strong>：附上二维码和/或填写收款人、银行、账号（下次可选"使用已记录的"）· <strong>工作凭证</strong>（如申报截图）可添加多个文件 — 选择、拖放，或点击框内按 Ctrl+V 粘贴截图 · 在卡片完成/取消前可多次记录 · 按钮上的数字 = 该卡的费用数（黄色 = 仍有未报销）· 保存只是记录，尚未生成报销
    <br><strong>多人共用一个二维码/账户（群组）：</strong>勾选员工 → 管理所选 → <strong>"记录费用（共用付款渠道）"</strong> → 填写项目及默认金额（如 1. 更换雇主费 400 · 2. 保险 590 · 3. 体检证明）→ <strong>按人勾选表格</strong>，每人金额可单独修改（每列"全选 / 全不选"），自动计算每人、每项及总额 · 一个共用付款渠道，或<strong>"暂不 — 之后再填"</strong> · 凭证按人分开 · 在该菜单没有进行中工作卡的人会被跳过
    <br><strong>之后继续：</strong>勾选群组中任一成员 → 管理所选 → 记录费用 → 显示已有群组 → <strong>"打开群组"</strong> → 修改项目、填写二维码/账号（全员适用）、添加凭证、加入勾选的人，或取消"在群组中"移出 · 员工卡上群组费用显示"群组 #…"及"打开群组"按钮 · 成员仍可在卡上另行添加个人费用 · 已在报销单中的人员及该群组的付款渠道不可再修改
    <br><strong>会计创建报销单：</strong>勾选员工 → 管理所选 → <strong>"创建报销单"</strong> → 勾选费用（即时显示合计）→ 创建 → 单号 EC-年-序号 · 已在报销单中的费用<strong>被锁定</strong>，不能修改/删除，也不能重复报销
    <br><strong>财务中心 → "费用报销单"标签：</strong>按<strong>付款渠道</strong>分组（共用二维码只显示一次，附转账金额和所有人）· 流程：<strong>待批准 → 批准</strong>（有批准权限者）<strong>→ 记录付款</strong>（日期、账户、凭证 — 选择账户后自动作为支出计入账簿）· 可撤销付款（冲销账簿分录 — 已关账的日期除外）· 未付款的报销单可取消，其费用恢复为可报销
    <br><strong>在报销单中填写付款渠道：</strong>"尚未指定付款渠道"的部分有"现在填写付款渠道"框（二维码 / 账户 / 文件），可现在填写或之后再填 · 已填写的可点"修改付款渠道"（群组渠道对群组内所有人生效）· 报销单付款前均可修改
    <br><strong>费用报销单页面：</strong><strong>"待报销费用"</strong>标签列出所有已记录费用但尚未报销的员工（照片、护照、工作许可、工作、项目、渠道、凭证、日期），可搜索/按菜单筛选，勾选后直接"创建报销单" · <strong>"按期间统计报销"</strong>（日/周/月/年）：期初结转（期初已批准未付）· 新建 · 批准 · 已付 · <strong>期末结转</strong>（期末已批准未付 — 每天结清则为 0）· 待批准 · <strong>当前</strong>：已批准待付金额与公司银行账户余额对比（是否足够）及未付报销单的等待天数 · 财务中心概览有汇总卡：待报销 / 待批准 / 已批准待付（最久等待天数）/ 本月已付
    <br><strong>付款凭证：</strong>报销单批准（或已付款）后，报销单页面的每个付款渠道有两栏成对保存 — <strong>转账凭证 / 付款证明</strong> 和 <strong>收款方系统出具的收据</strong>（每栏可多个文件）· 群组二维码只需附一次，适用于全员 · 未附的栏位显示黄色，并显示"付款凭证 x/y 个付款渠道"· 报销单列表会标出已付款但尚无凭证的单据 · 这些文件在 PDF 中排在该渠道二维码页之后
    <br><strong>在财务中查看费用：</strong>分期（Payment History &amp; Details）显示"这些员工的办理费用"：合计、有费用的人数及每人平均（大致成本）· 每位员工行有"费用 ฿…"标签（群组费用显示"群组"）— 点击即可在上层查看该员工的费用明细 · 群组表格、创建报销单窗口和报销单页面的人员列表显示照片、护照号和工作许可号
    <br><strong>附加转账凭证 / 收据（新的附件框）：</strong>每个框显示所附文件的缩略图（PDF 显示第一页及页数）· 指向图片即放大约 6 倍 · 点击图片逐个查看（&lt; &gt; 或方向键，Esc 关闭）· 添加文件 3 种方式："添加凭证 / 添加收据"· 拖放 · <strong>点击框后按 Ctrl+V</strong>（截图或已复制的文件）· 每个文件单独上传并显示进度，失败的文件可"重试"而不影响其他文件 · 无需刷新页面 — 每个渠道都有凭证后"记录付款"自动可用 · 删除按钮（垃圾桶）位于图片下方的文件名栏，始终可见、易于点击（指向时变红）— 放大图显示在图片旁边，不会遮住删除按钮，指向文件名栏不会放大 · 也可在文件查看器中删除（顶部"删除"）· 每次都会确认 · 文件大小与员工文件相同 — 程序本身不设上限，以服务器可接受的为准
    <br><strong>在报销单页面编辑员工：</strong>报销单页面每位员工下方有 <strong>"编辑员工 / 附加文件"</strong> 按钮 — 打开与员工菜单相同的编辑窗口（所有标签页，包括附件），覆盖在报销单上，可直接从一张报销单为每位员工附加个人收据或回执文件，无需去其他菜单查找 · 保存后报销单上的姓名/证件号立即更新，无需刷新 · 任何状态都可用（包括已付款）· 仅有编辑员工权限的用户可见 · 若员工菜单设有密码且尚未输入，会在新标签页打开编辑页以输入密码（报销单页面保留）· 已删除的员工显示"员工已删除"而非按钮
    <br><strong>返回 / 完成：</strong>顶部的 <strong>"返回报销单列表"</strong>（深色，醒目），页面底部有 <strong>"完成"</strong> + "返回报销单列表" — 返回时保留之前的筛选/页码
    <br><strong>后台生成 PDF / ZIP：</strong>点击 PDF 或 ZIP 后，Download Center 打开并显示进度，完成后自动下载（可关闭去做其他事，24 小时内可在 Download Center 下载）· 文件极多或极大的报销单会按顺序拆成多个 PDF 放入 ZIP，而不会失败 · 无法打开的文件会有提示页并在 Download Center 列出
    <br><strong>文件：</strong>"PDF — 全部合为一个文件" = 汇总页（人员、项目、合计、各渠道金额、签名栏）→ 各渠道二维码页 → 每人页面及全部凭证 ·"ZIP — 每人一个 PDF" = 汇总 + 每人一个 PDF（含其付款二维码）
    <br><strong>批准与签名（内部控制）：</strong>报销单页面显示 3 个步骤 — <strong>申请人 → 批准人 → 付款人</strong>，附姓名、日期和签名 · 两种批准方式：
    <ol class="mb-1">
        <li><strong>在系统中批准</strong> — 授权批准人点击"批准"（记录其姓名和签名）· <strong>报销单创建人不能自行批准</strong>（制单与审核分离）— 即使是 Super Admin 也须由他人批准</li>
        <li><strong>记录纸质签字批准</strong> — 财务人员选择签字人（授权批准人，或输入姓名/职位）、签字日期，并<strong>必须附上带签名文件的扫描件/照片</strong>作为证据 · 系统记录由谁录入 · 该文件在 PDF 中紧随汇总页</li>
    </ol>
    <strong>PDF：</strong>只签已完成的步骤 — 刚创建：仅申请人 · 已批准：加批准人 · 已付款：3 个全部 · 签名来自 Super Admin 与用户账户关联的"员工资料"（未关联则打印账户名称）·
    <strong>批准后更改付款渠道</strong>，报销单退回待批准（收款人变更须重新批准）·
    <strong>每个付款渠道都附上转账凭证后才能记录付款</strong> · 期间报表区分"系统内"/"纸质签字"批准，报销单列表显示批准方式
    <br><strong>权限：</strong>"在员工工作卡记录费用" ·<strong>"财务人员：创建 / 支付 / 取消报销单并记录纸质批准"</strong> ·<strong>"报销单授权批准人（可在系统中直接批准）"</strong> — 后两项须由 Super Admin 逐个用户勾选（Admin 不会自动拥有）· 没有这些权限则看不到批准按钮，也无法以任何方式批准
</div>

<h4><i class="bi bi-lightbulb me-2"></i>使用小贴士</h4>

<div class="manual-tip">
    <strong>搜索框:</strong> 财务菜单的每个页面(概览、Workflow、注册/续期决议、手动开单、贷项通知单、税务发票、预扣税凭证、总账、审计日志)输入姓名的一部分,系统会立即显示匹配的建议(无需输入完整姓名);点击建议即可立即筛选列表
</div>

<div class="manual-tip">
    <strong>增值税 7%:</strong> 泰国的默认税率，四舍五入保留 2 位小数
</div>

<div class="manual-tip">
    <strong>预扣税 3% vs 5%:</strong> 3% = 一般服务费，5% = 财产/人员租赁费
</div>
<div class="manual-tip">
    <strong>未付清账单的收据：</strong>项目和合计按账单显示，并增加<strong>已付</strong>和<strong>未付余额</strong>两行 —— 大字金额和大写金额为实际收到的款项（已付清的账单与以前相同）。如需单次付款的收据，请从该笔付款开具。
</div>
<div class="manual-tip">
    <strong>收据 / 税务发票 / 垫付款收据的日期：</strong>可在收据 / 税务发票菜单及分期选择窗口的"单据日期"栏自行设定（可选过去日期，不能晚于今天）——用于客户在开具收据前已转账的情况，使日期与转账单一致 · 单笔付款收据（每笔付款的 Doc 按钮）默认使用付款日期，可修改 · 发票和报价单始终使用当天日期
</div>

<div class="manual-warn">
    <strong>已开具(Issued)的税务发票无法修改:</strong> 依法禁止修改 —— 必须作废后重新开具新发票
</div>

<h4><i class="bi bi-question-circle me-2"></i>常见问题</h4>
<dl>
    <dt>Q: 找不到选择银行账户的选项?</dt>
    <dd>A: 必须先在财务档案中创建账户 —— 前往 Financial Profiles → 选择档案 → 添加账户</dd>

    <dt>Q: 税务发票号码是连续的吗?</dt>
    <dd>A: 是连续的 —— 系统始终会在同一税务年度内接续上一张发票编号，不会中断</dd>

    <dt>Q: 可以删除开错的税务发票吗?</dt>
    <dd>A: 可以<strong>作废(Void)</strong>，但无法真正删除 —— 发票号码仍会保留在系统中以维持顺序</dd>
</dl>
