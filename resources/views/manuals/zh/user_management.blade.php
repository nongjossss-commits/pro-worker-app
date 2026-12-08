{{-- User Manual: User Management (Chinese) --}}

<h4><i class="bi bi-person-fill-gear me-2"></i>这个菜单是做什么的?</h4>
<p>
    <strong>"用户管理(User Management)"</strong> 菜单用于创建/编辑/删除
    系统的<strong>用户账户</strong>，并为每个人分配<strong>角色(Role)</strong>，
    同时可以在页面底部查看每个角色的<strong>权限(Permissions)</strong>
</p>

<h4><i class="bi bi-person-check me-2"></i>谁可以进入这个菜单?</h4>
<ul>
    <li><span class="manual-role">Super Admin</span> <span class="manual-role">Admin</span> —— 可以进入</li>
    <li>(Super Admin 可以看到所有 super-admin 用户；Admin 可以看到除 super-admin 以外的所有人)</li>
</ul>

<h4><i class="bi bi-layout-text-window me-2"></i>页面外观</h4>
<ol>
    <li><strong>搜索栏</strong> + 按角色筛选 —— 输入姓名或邮箱的一部分,系统会立即显示匹配的建议(无需输入完整内容);点击建议即可立即筛选列表</li>
    <li><strong>角色标签栏</strong> —— Super Admin、Admin、Caretaker、Staff、Employer</li>
    <li><strong>用户表格</strong> —— 姓名、邮箱、状态、操作</li>
    <li>页面底部的<strong>"角色与权限"区块</strong>(仅拥有 manage-roles 权限者可见) —— 查看所有角色及其关联的权限</li>
</ol>

<h4><i class="bi bi-list-check me-2"></i>使用步骤</h4>

<h5>1. 创建新用户</h5>
<div class="manual-step">
    <ol class="mb-0">
        <li>点击"+ 新增用户"</li>
        <li>填写姓名、邮箱、密码</li>
        <li>选择角色(例如 Staff、Caretaker)</li>
        <li>点击"保存" —— 该用户即可登录</li>
    </ol>
</div>

<h5>2. 更改用户角色</h5>
<div class="manual-step">
    点击用户姓名 → 选择新角色 → 保存
</div>

<h5>3. 启用/停用账户(状态)</h5>
<div class="manual-step">
    点击用户行上的状态开关 —— Active(启用)= 可登录，Inactive(停用)= 无法登录
</div>

<h5>4. 重置密码</h5>
<div class="manual-step">
    点击姓名 → 点击"更改密码" → 输入新密码 → 保存
</div>

<h5>5. 查看各角色的权限</h5>
<div class="manual-step">
    滚动至页面底部 —— "角色与权限"区块会显示所有角色及其关联的权限
</div>

<h5>6. 按用户设置的权限</h5>
<div class="manual-step">
    用户编辑页列出可逐人授予或撤销的权限:<strong>更新进度步骤</strong>(勾选步骤;Admin/Staff 默认有,Caretaker 没有)·<strong>编辑员工</strong>(员工资料、预约、登录信息 —— 与勾选步骤分开)·<strong>管理工作流程</strong>(创建工作、设置步骤和通知)·<strong>管理财务</strong>(价格、账单、收款)·<strong>移动附件</strong>(超级管理员可授予特定 Admin/Staff)。
</div>

<h5>7. 雇主账号与 Pro Walker Labour 账号</h5>
<div class="manual-step">
    <strong>Employer</strong> 账号只能看到自己公司的数据,不能进入工作菜单(Pre-Production / Workflow / 决议)。Pro Walker Labour 账号(会计 / 股东 / 组长 / 组员)只能由超级管理员创建,且只能访问 Labour 模块。
</div>

<h5>8. 登录与安全</h5>
<div class="manual-step">
    关闭浏览器或应用后必须重新登录;程序的页面全部关闭超过 5 分钟会自动登出。"记住我"只在该设备上记住邮箱(密码请交由浏览器保存)。连续多次输错密码会暂时禁止登录。
</div>

<h4><i class="bi bi-lightbulb me-2"></i>使用小贴士</h4>

<div class="manual-tip">
    <strong>Pro-Worker 中的 5 种角色:</strong>
    <ul class="mb-0 mt-1">
        <li><span class="manual-role">Super Admin</span> —— 拥有全部权限</li>
        <li><span class="manual-role">Admin</span> —— 拥有除 Super Admin Settings 外的全部权限</li>
        <li><span class="manual-role">Staff</span> —— 处理日常工作(雇员、雇主、财务)</li>
        <li><span class="manual-role">Caretaker</span> —— 负责管理雇员(不可删除)</li>
        <li><span class="manual-role">Employer</span> —— 登录查看自身数据的客户</li>
        <li><strong>财务人员（费用报销单）</strong>和<strong>报销单授权批准人</strong> — 由 Super Admin 逐个用户勾选（Admin 不会自动拥有）· <strong>关联的员工资料（签名）</strong>：Super Admin 选择有已保存签名的"员工资料"— 该签名打印在报销单上此用户签字处（申请人/批准人/付款人）· 未关联则打印账户名称 · 一份员工资料只能关联一个账户 · <strong>超级管理员默认可以批准报销单</strong>（2026-11-30）— 其他超级管理员可在用户编辑页取消勾选"报销单授权批准人"以收回该账号的权限，重新勾选即可恢复</li>
        <li><strong>不收费：申请 / 批准 / 取消</strong>（2026-11-30）— Super Admin 默认拥有 · Admin / Staff 须由 Super Admin 逐个勾选 · 任何人不能批准自己的申请，须由另一位有权限的人批准（见财务手册）</li>
        <li><strong>在注册决议中被取消的员工：查看 / 恢复到员工菜单</strong>（2026-12-08）— Super Admin 默认拥有 · Admin / Staff 须由 Super Admin 逐个勾选 · 勾选后侧边栏会出现该菜单（见注册决议手册第 6 节）</li>
        <li><strong>账户安全（2026-12-01）：</strong>已关闭自助注册——新账户只能由 Admin / Super Admin 在此菜单创建 · 未设置角色的账户无法登录（系统会登出并提示）· 客户（雇主）账户只能看到自己的数据，只能使用工单、聊天、个人资料 / 密码和下载单据 · Caretaker 只能处理自己负责的雇主 · 任何菜单都不能上传脚本 / 网页 / 程序文件（.php .html .svg .js .exe 等）· 菜单密码每分钟最多尝试 10 次</li>
        <li><strong>员工文件（试行 2026-12-01）：</strong>照片和文件（护照、证件、签名、转账单等）仅限已登录且有权查看该客户的人打开——员工在各页面照常使用，但复制给外部人员的文件链接将无法打开（需登录）· 品牌标志仍可公开访问 · <strong>Super Admin → 操作日志 →“文件访问记录”</strong>：谁在哪天打开了哪个员工的文件、几次（可按姓名 / 护照搜索）</li>
    </ul>
</div>

<div class="manual-warn">
    <strong>注意:</strong> 请勿将 <strong>Admin</strong> 角色授予非管理层人员 —— Admin 拥有删除和编辑所有内容的权限
</div>

<h4><i class="bi bi-question-circle me-2"></i>常见问题</h4>
<dl>
    <dt>Q: 删错用户了，还能找回来吗?</dt>
    <dd>A: 前往 Central Trash → 点击恢复(仅限 Super Admin)</dd>

    <dt>Q: 可以更改某个角色的权限吗?</dt>
    <dd>A: 无法通过界面操作 —— 需要通过命令行(Tinker)或修改 Seeder 完成</dd>

    <dt>Q: 为什么我的 Staff 用户无法进入某些菜单?</dt>
    <dd>A: 请查看"角色与权限"区块 —— 确认 Staff 拥有哪些权限，如有缺失，请联系 Super Admin 添加</dd>
</dl>

<div class="manual-tip">
    <strong>查看被替换的旧文件（保留 30 天）：</strong>Super Admin 始终可以 —— 管理员或其他用户需要 Super Admin 在其用户页面勾选此权限（与"移动附件文件"相同）
</div>
