{{-- User Manual: P Production (Chinese) --}}

<h4><i class="bi bi-clipboard-data-fill me-2"></i>这个菜单是做什么的?</h4>
<p>
    <strong>"P Production"</strong> 菜单是办公室所有正在处理工作的中枢 ——
    从在 Sales 菜单成交的新客户 → 进入文件准备阶段(Pre-Production)
    → 再转交给 Workflow 继续处理
</p>

<h4><i class="bi bi-person-check me-2"></i>谁可以进入这个菜单?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> <span class="manual-role">Staff</span> —— 拥有完整权限</li>
    <li><span class="manual-role">Caretaker</span> —— 可处理日常工作(员工资料、预约),但不能修改工作流程结构或财务数据;获得"更新进度步骤"权限后才能勾选步骤</li>
    <li><span class="manual-role">Employer</span>(客户账号)—— 无法进入此菜单</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>页面外观</h4>
<ol>
    <li>顶部的<strong>统计摘要卡片</strong> —— 即将到期、进行中、待审核的工作数量</li>
    <li><strong>记分板上的「未开始」数字</strong> —— 只统计<strong>尚未完成</strong>且未勾选第一步的雇员（与 Workflow 相同）· 已完成的不计入 · 点击即可筛选，名单与数字一致</li>
    <li><strong>记分板上的步骤数字：</strong>统计最新勾选步骤为该步骤的人，包括 24 小时内刚完成的人（绿色卡片仍显示），不包括已移入历史的人 · 点击数字筛选，显示的卡片及卡片内的名单与数字一致</li>
    <li><strong>搜索框</strong> —— 输入雇主或雇员姓名的一部分,系统会立即显示匹配的建议(无需输入完整姓名);点击建议即可立即筛选列表 · 可按姓名（泰文/英文）、护照号、工作许可号、身份证号、RA 号、粉卡号和<strong>申请号</strong>搜索 —— 包括 Workflow / Pre-Production 工作卡上以及注册/续期决议卡上的申请号 · 输入时弹出的建议与按「搜索」使用相同规则</li>
    <li><strong>两个搜索框</strong> —— 第一个框可输入雇员(姓名/护照/各类编号)、雇主或项目负责人，然后从列表选择：选雇员 = 只显示该人，选雇主 = 只显示该雇主，选负责人 = 该负责人名下的所有雇主(输入后按 Enter = 按输入文字搜索) · 第一个框有内容后第二个框才可用，用于在第一个框的结果中进一步缩小范围，可输入同样类型的内容 · 在雇主卡片中，搜索词匹配雇主/负责人时显示其全部雇员，匹配雇员时只显示匹配的雇员</li>
    <li><strong>筛选栏</strong> —— 按雇主、业务负责人、工作类型(MOU/签证)筛选</li>
    <li><strong>工作卡片</strong> —— 每张卡片显示销售人员照片 + 雇主名称 + 雇员人数 + 各步骤状态</li>
    <li><strong>"Send to Workflow" 按钮</strong> —— 将工作送入 Workflow 流程(仅限拥有 approve-production 权限的角色)</li>
    <li><strong>没有进行中雇员的雇主卡片</strong>（全部完成/取消，或<strong>雇员已删除到回收站</strong>）—— 显示为灰色、数量为 0，始终排在最后 · 有进行中雇员的卡片排在前面（按雇主编号）· 已删除的人不计数，从回收站恢复后会自动回来</li>
    <li><strong>使用"管理所选项目"工具后回到原位置：</strong>例如自动生成 PDF、高级编辑 —— 完成（或取消）后回到原页面，之前展开的雇主卡片会重新展开，滚动回原来的位置（页面及卡片内的名单），已选的雇员仍保持勾选，可直接继续工作 · 正常打开菜单仍从顶部开始</li>
    <li><strong>员工卡上的"费用"按钮：</strong>记录办理费用（如更换雇主费、保险），附收款人二维码/账户和工作凭证文件 — 在卡片完成前可多次记录 · "管理所选"栏中有"记录费用（共用付款渠道）"（多人共用一个二维码）和"创建报销单"（会计）— 详见财务手册第 13 节</li>
    <li><strong>卡片上的费用状态：</strong>"费用"按钮按状态计数 — <span class="badge bg-warning text-dark">2</span> 尚未报销 · <span class="badge bg-info text-dark">1</span> 已报销未付 · <span class="badge bg-success">✓1</span> 已付（指向可看金额）· 有未报销时为黄色，全部已付为绿框 · 新增筛选：<strong>尚未报销 / 已报销未付 / 部分已付 / 已全部支付</strong>（1 项已付 + 1 项未报销会同时计入"尚未报销"和"部分已付"）· 费用窗口：按状态的金额、"已全部支付"/"部分已付"提示、每项费用状态清楚、报销单号可在财务中打开（整张单，包括其他人的费用）、已批准/已付的费用显示批准人、付款日期、付款人、账户和付款凭证（凭证/收据）可点击查看 — 财务菜单未用密码解锁时改为显示前往报销单的链接</li>
    <li><strong>报销单快捷入口 / 删除费用（2026-12-04）：</strong>工作卡"费用"弹窗中，尚未报销的费用有 <strong>"前往报销单"</strong> 按钮（组费用为 <strong>"在报销单页面查看该组"</strong>）— 打开报销单页面，只显示该费用 / 整个组，并已勾选，可直接创建报销单 · 也可勾选多名员工 → "管理所选" → <strong>"在报销单页面打开"</strong>（没有待报销费用的人会列出姓名）· 组费用有 <strong>"移出该组"</strong>（删除此人在组内的费用，不会留在待报销列表）, 组窗口有 <strong>"删除整个组"</strong> · 已在报销单上的费用不能删除（需先从报销单移除）· 弹窗标题处有 <strong>"前往工作卡"</strong> 链接，可从任何页面回到此卡</li>
    <li><strong>"办理费用"筛选：</strong>在雇主列表上方 — 全部 / 已记录 / 尚未记录（附数量）— 筛选已展开雇主卡中的员工卡，查看谁还没有记录费用</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>使用步骤</h4>

<h5>1. 打开工作查看详情</h5>
<div class="manual-step">
    点击工作卡片 → 进入 Edit Job 页面，内含多个标签：雇员、文件、财务、进度
</div>

<div class="manual-tip">
    <strong>从所选员工创建工作（Create Project 页面）：</strong>在员工 / 雇主 / 分组 / 通知菜单勾选员工后点击创建工作 → <strong>选择工作类型（必填）</strong> → Standard（单一雇主）或 Independent（多雇主——每个雇主一张卡片）→ 工作会加入 Pre-Production 中该工作类型的标签，与在此菜单添加员工相同（已有同类进行中工作的员工不会重复添加）·（2026-12-01：此页面以前点创建会卡死——已修复）
</div>

<h5>2. 逐一编辑雇员信息</h5>
<div class="manual-step">
    在"雇员"标签中 —— 每张雇员卡片都有编辑、查看文件、上传照片按钮。
    可使用<strong>文件扫描(Document Scanner)</strong>功能直接从相机拍照上传至系统
</div>

<h5>3. 添加自定义字段(Custom Field)</h5>
<div class="manual-step">
    某些工作需要额外的特殊信息 —— 点击卡片上的"Fields"按钮 → 根据需要新增字段
    (例如"体检证明编号"、"入职培训日期")
</div>

<h5>4. 将工作送入 Workflow</h5>
<div class="manual-step">
    文件准备就绪后 → 点击 <strong>"Send to Workflow"</strong> 按钮
    <div class="manual-warn mt-2 mb-0">
        <i class="bi bi-exclamation-triangle-fill"></i>
        仅限拥有 <code>approve-production</code> 权限的角色(Admin/Super Admin)
    </div>
</div>

<h5>5. 整批一次性发送(Bulk Send)</h5>
<div class="manual-step">
    如同一份 MOU 下有多名雇员 —— 点击 MOU 卡片上的"整批发送"按钮，一次性全部送出
</div>

<h5>6. 工作单中的财务标签(Financial Tab)</h5>
<div class="manual-step">
    打开 Edit Job → 点击 <strong>"Financial"</strong> 标签，或点击雇主卡片上的"财务"按钮
    <ul class="mb-0">
        <li>可在同一份工作单中<strong>创建多个财务标签</strong>(例如"缅甸 MOU 服务费"、"转雇主分期")
            —— 点击 <strong>"+ 新增标签"</strong> → 命名标签(必填 —— 不可为空 / 不可重复)</li>
        <li>点击 <i class="bi bi-pencil-square"></i> 图标，或<strong>双击标签名称</strong>，即可重命名</li>
        <li>点击 <i class="bi bi-trash"></i> 图标删除标签(会出现确认提示 + 显示影响范围)</li>
    </ul>
</div>

<h5>7. 设置按人头计价 + 分期备注</h5>
<div class="manual-step">
    在财务标签中选择 <strong>"按人头(Per-head)"</strong> 模式：
    <ul class="mb-0">
        <li><strong>按分期设定税务（2026-11-30）：</strong>每期的 Payment History 中有<strong>"本期税务"</strong>框 — VAT 开/关、税率、价格已含 VAT、预扣税（WHT）开/关及税率 · 显示单据上的税前 / VAT / 合计 / WHT / 净额 · 用于该分期开出的单据（本期发票、各笔收款的收据/税务发票）· <strong>不改变分期的应收金额、余额和状态</strong>· 标签的"代垫款与税"设定用于<strong>单据中心</strong>的单据，并作为新分期的初始值 · 更新前已建立的分期保存更新当日的标签设定（单据数字与以前完全相同），之后修改标签设定不影响它们</li>
        <li><strong>按价格档位的报价单：</strong>单据中心 → 报价单 → <strong>"选择价格档位 / 员工..."</strong> → 为每个价格输入人数，或"选择员工"按姓名选择（人数自动计算 — 每人只属于一个价格）→ 选择显示合计 / 附上所选员工名单 / 包含代垫款项目 →"生成报价单" · 按标签的税务设定 · 打印单据，不保存</li>
        <li><strong>价格档位 = 本标签的价格选项（2026-11-30）：</strong>只设价格 + 备注 — <strong>不再需要先把员工放进档位</strong>（已移除选择员工按钮）·"已在分期中"显示使用此价格的分期员工人数 · 下方显示 员工总数 / 已在分期中 / 尚未加入分期 / 尚未定价 · <strong>"已在分期中"和"尚未定价"仅计尚未付清的分期</strong> — 已付清的分期不计入，数字随未完成的工作增减（已付清的见"已付清"标签）·"尚未加入分期"= 从未加入任何分期的员工</li>
        <li><strong>"+ 新增分期"：</strong>此工作卡中尚未加入本标签任何分期的员工会直接列出 → 勾选后每人名字旁有档位选择框（或"尚未定价"）·<strong>"为所有勾选者设定价格"</strong>一次设定全部 · 金额即时计算（尚未定价者不计入）· 以旧方式放进档位的员工会自动选好原档位</li>
        <li><strong>之后再定价：</strong>有人尚未定价的分期显示黄色"尚未定价：N 人"标签 — 点击（或 Payment History → Edit Employees），在该员工行按<strong>"设定价格"</strong>选择档位 → Update · 金额重新计算 · 选"尚未定价"可取消价格</li>
        <li><strong>应收总额</strong>（按人头）= 已在分期中且已定价员工的价格 · 员工卡片上的财务状态在员工加入分期后才改变 · 分期中的价格固定 — 之后修改档位价格不影响已建分期 · 原有数据：以前放进档位的员工保持原价格，原有账单价格不变</li>
        <li>新增价格档位(Tier) —— 每个档位包含价格 + <strong>备注</strong></li>
        <li>点击<strong>备注框</strong>或 <i class="bi bi-pencil-square"></i> 图标，打开大窗口进行编辑(附 500 字符计数器 + Ctrl+Enter 保存)</li>
        <li>该备注也会显示在按此分期开具的发票/收据上</li>
        <li>点击 <i class="bi bi-trash"></i> 删除分期 —— 会出现确认提示，若有雇员已分配至该分期会另行警告</li>
    </ul>
    <br><strong>已全额付清的分期:</strong> 在"分期与付款"中，已全额付清的分期会在 <strong>当前项目</strong> 中保留 24 小时(显示"N 小时后移走"),然后移至 <strong>已全额付清</strong> 标签 —— 点击该标签即可回看或照常开具文件。合计与财务汇总仍计入所有分期。若分期再次变为未付清(例如删除付款),会自动回到当前项目。在已全额付清标签中可选择<strong>付清月份</strong>(默认最新月份),并显示分期数 / 净额 / 已收款合计;选择"所有月份"显示月度汇总表 —— 点击月份即可查看该月的分期。
    <br><strong>左栏分为标签:</strong> <strong>价格</strong>(模式 + 价格档)· <strong>垫付与税务</strong>(垫付款 + VAT / WHT)· <strong>汇总</strong>(财务汇总)· <strong>文件</strong>(报价单 / 发票 / 税务发票 / 收据 + 收款方)—— 在顶部切换，无需长距离滚动 · 标签下方的条始终显示应收总额 / 已付合计 / 未付余额 · 保存按钮位于价格和垫付与税务标签(一次保存两者)· 每个价格档的备注框高度随文字(短则一行)
    <br><strong>"固定总价(Fixed Total)"模式 —— 现可添加多个项目:</strong> 不再只有一个总额输入框 —— 点击 <strong>"Add Item"</strong> 可新增多行，每行各自填写<strong>金额 + 备注</strong>(例如"车费 5,000"、"午餐费 3,000")。系统会自动把每行相加为项目总价值。
    <br><strong>在分期中使用固定总价项目:</strong> 在固定总价模式下点击 <strong>"+ 新增分期"</strong> 时，会出现已保存项目的勾选列表 —— 勾选需要的项目，金额会自动相加，且每个项目会在发票/收据上各自显示为一行(不再合并成一行、用逗号分隔)。<strong>已用于某个分期的项目会同时从勾选列表和左侧"价格"标签页中消失</strong>(价格标签页只列出尚未使用的项目)，避免重复开账，与已开账的按人头计价员工逻辑一致 —— 删除该分期后，该项目会立即重新出现在价格标签页中，可再次选用或编辑(金额、备注)。页面最上方的"应收总额"始终包含已使用的项目在内(不会因部分开账而减少)；价格标签页列表下方的"总计(尚未开账)"则只统计当前仍显示的项目。
    <br><strong>附加费用(付款记录与详情):</strong> 每个分期的"付款记录与详情"页面中，折扣卡片旁有<strong>"附加费用"</strong>卡片 —— 填写原因(例如"车费"、"餐费")与金额，点击"加入此账单" → <strong>每项都是单独一行</strong>，显示在按钮下方(按 ✕ 删除)，并计入总额(显示为"工作费用 + 额外费用")· 按"Update"保存 · 打印的账单/发票中<strong>每项都有单独一行</strong>，各行合计等于总额 · 个人收款：每项在雇员名单后单独一行，可像雇员一样填写收款 · 已收款的项目不能删除(请先删除该收款)· 勾选/取消雇员不会让额外费用从总额中消失 · 旧账单中写在备注里的("+ 车费: ฿500.00")已自动转为单独项目(金额不变)
    <br><strong>修改分期中的雇员(Edit Employees):</strong> 列表只显示本分期的雇员 · <strong>取消勾选</strong> = 该行变红"按 Update 后将移出此期账单"→ 按 Update 后移出本分期，恢复为"尚未开账单"，可修改其价格档，也可再次加入(按当时的价格档计价)· 或在该行点击<strong>"更改价格档"</strong>选择新的价格档 = 以新价格保留在本分期(价格档须已保存)· 上方的<strong>"添加雇员"</strong> = 已设定价格且尚未加入任何分期的雇员，按 + 加入(绿色行"新")· 总额立即重新计算 · 本分期中<strong>已个人收款</strong>的雇员不能移出(请先删除这些收款)· 按人头计费的账单至少保留 1 名雇员 · 本期每一行都有<strong>"修改价格"</strong>按钮 —— 即使<strong>已收款</strong>也可修改（价格提高 = 本期重新有欠款）· 降价后若<strong>已收款超过新总额</strong>，会显示提醒，按 Update 时需选择如何处理多收金额：<strong>计为额外收入</strong>（账单添加一行"多付款（计入收入）"）· <strong>退款给客户</strong>（选择退款日期和账户 —— 记入账簿支出）· <strong>用于该雇主的其他账单</strong>（欠款足够的账单 —— 银行无资金变动）· 或（个人收款）<strong>计入本账单其他仍欠款的人</strong> · 账单所收金额永远不超过账单金额，每人所收不超过其价格 · 产生的记录（退款/转账/内部调整）在付款列表中带标签显示，不能编辑或开收据 —— 删除 = 撤销（账单间转账两张账单同时撤销）· 有转账的账单需先撤销转账才能删除 · <strong>开账单后被取消</strong>的雇员(在 Workflow 中取消、整张卡片取消，或在注册/续期决议中取消)仍保留在原分期中，金额不变，并标记"已取消"(个人收款中也是)—— Cancelled 只显示这些人 · 若需对被取消的人按另一价格收费，可从"添加雇员"加入分期(带标记) · 开账单后<strong>被删除</strong>的雇员(在回收站中 —— 在 Workflow 卡片或员工菜单中删除)仍保留在原分期中，金额不变，带红色"已删除"标签，随账单打印的雇员名单在姓名后显示"(ถูกลบ / Deleted)"· 已删除的人不会出现在新分期的可选名单中
</div>

<h5>8. Pre-Production 中的分组</h5>
<div class="manual-step">
    点击员工卡片上的 <strong>分组</strong> → 选择或新建分组;员工列表按分组显示,与 Workflow 相同。可在分组标签上重命名/删除;"无分组"将员工移出分组。
</div>

<h5>9. 管理准备步骤(Steps 按钮)</h5>
<div class="manual-step">
    在同一窗口新增 / 重命名 / 删除 / 拖动排序准备步骤,无需刷新(Pre-Production 的步骤与 Workflow 的步骤分开)。
</div>

<h5>10. 多卡片标签页与发送到 Workflow</h5>
<div class="manual-step">
    <strong>多卡片</strong>标签页(如 MOU 引进)的每张卡片会作为独立工作发送到 Workflow,不会与同一雇主的其他卡片合并。
</div>

<h5>11. 重复检查 + 工作核查模式</h5>
<div class="manual-step">
    新增员工时若 护照 / 工作证 / 粉卡 / 身份证号 / RA 编号 与现有员工相同会提示。本菜单是<strong>工作核查模式</strong>覆盖的 4 个菜单之一(详见 Workflow 手册)。 · 直接在工作卡片上填写<strong>RA 号码</strong>或<strong>Outsource 登录邮箱</strong>时，保存前同样会提示 —— 其他员工已使用的邮箱无法保存
</div>

<h4><i class="bi bi-lightbulb me-2"></i>使用小贴士</h4>

<div class="manual-tip">
    <strong>快速查看整体状态:</strong> 卡片颜色表示紧急程度 —— 黄色 = 即将到期，红色 = 已逾期
</div>

<div class="manual-tip">
    <strong>Pre-Production 与 Workflow 的区别:</strong> 本菜单中的工作属于 Pre-Production(文件准备阶段)，
    点击 Send to Workflow 后，工作会移至"Workflow"菜单
</div>
<div class="manual-tip">
    <strong>发送到 LINE 聊天：</strong>将卡片上的 <i class="bi bi-grid-3x2-gap-fill"></i> 按钮拖入聊天，或点击以复制文本 / 卡片图片 / 分享 —— 详见雇员菜单手册第 11 节
</div>
<div class="manual-tip">
    <strong>经办人（卡片右下角的 <i class="bi bi-person-badge-fill"></i> 按钮）：</strong>选择系统用户，或选择"外部人员（自行输入姓名）"并输入姓名，或选择"无"以清除——在登记、续期（所有标签）、Pre-Production 和 Workflow 中操作相同 · 自行输入的姓名显示"(外部)" · 选择经办人不会改变卡片状态
</div>

<div class="manual-warn">
    <strong>注意:</strong> 已送入 Workflow 的工作，无法再在 Production 中编辑 —— 需前往 Workflow 中修改
</div>

<h4><i class="bi bi-question-circle me-2"></i>常见问题</h4>
<dl>
    <dt>Q: 为什么看不到"Send to Workflow"按钮?</dt>
    <dd>A: 您的角色没有 approve-production 权限 —— 请联系 Admin 添加权限</dd>

    <dt>Q: 点击 Send to Workflow 后，工作去了哪里?</dt>
    <dd>A: 已移至"Workflow"菜单 —— 按雇主名称筛选即可找到</dd>

    <dt>Q: 雇员在 Production 处理期间离职了?</dt>
    <dd>A: 打开该雇员卡片 → 点击"离职" —— 该工作会自动从 Production 中移除</dd>
</dl>

<div class="manual-tip">
    <strong>员工卡片上的信息:</strong> 姓名下方最多显示 6 项详细信息 —— 与员工菜单卡片相同(Super Admin 可在 Super Admin 设置 →「雇员卡片信息」中选择和排序)· 国籍始终显示 · 每项都有<strong>复制按钮</strong> <i class="bi bi-copy"></i> —— 点一下即可复制，无需选中文字 · 编辑员工后卡片立即更新
</div>

<div class="manual-tip">
    <strong>工作卡片颜色:</strong> 左侧色条和光晕随续期进度显示 —— 深蓝 = 两项都已续(可完成),紫色 = 签证已续，琥珀色 = 工作证已续，绿色 = 已完成，灰色 = 已取消(卡片背景色保持不变)· 鼠标悬停时卡片上浮并带彩色阴影 —— 品牌色 = 准备中，绿色 = 已完成，灰色 = 已取消 · 鼠标悬停时卡片上浮
</div>
