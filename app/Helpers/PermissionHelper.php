<?php

namespace App\Helpers;

use Illuminate\Support\Facades\App;

class PermissionHelper
{
    protected static $maps = [
        'view-dashboard' => ['th' => 'ดูแดชบอร์ด', 'en' => 'View Dashboard', 'zh' => '查看仪表板'],
        'view-notifications' => ['th' => 'ดูการแจ้งเตือน', 'en' => 'View Notifications', 'zh' => '查看通知'],
        'manage-users' => ['th' => 'จัดการผู้ใช้งาน', 'en' => 'Manage Users', 'zh' => '管理用户'],
        'manage-roles' => ['th' => 'จัดการบทบาท', 'en' => 'Manage Roles', 'zh' => '管理角色'],
        'manage-settings' => ['th' => 'จัดการการตั้งค่า', 'en' => 'Manage Settings', 'zh' => '管理设置'],
        'view-trash' => ['th' => 'ดูถังขยะกลาง', 'en' => 'View Trash', 'zh' => '查看回收站'],
        'view-employers' => ['th' => 'ดูข้อมูลนายจ้าง', 'en' => 'View Employers', 'zh' => '查看雇主'],
        'create-employers' => ['th' => 'สร้างนายจ้าง', 'en' => 'Create Employers', 'zh' => '创建雇主'],
        'edit-employers' => ['th' => 'แก้ไขนายจ้าง', 'en' => 'Edit Employers', 'zh' => '编辑雇主'],
        'delete-employers' => ['th' => 'ลบนายจ้าง', 'en' => 'Delete Employers', 'zh' => '删除雇主'],
        'restore-employers' => ['th' => 'กู้คืนนายจ้าง', 'en' => 'Restore Employers', 'zh' => '恢复雇主'],
        'force-delete-employers' => ['th' => 'ลบนายจ้างถาวร', 'en' => 'Force Delete Employers', 'zh' => '强制删除雇主'],
        'view-employees' => ['th' => 'ดูข้อมูลลูกจ้าง', 'en' => 'View Employees', 'zh' => '查看员工'],
        'create-employees' => ['th' => 'สร้างลูกจ้าง', 'en' => 'Create Employees', 'zh' => '创建员工'],
        'edit-employees' => ['th' => 'แก้ไขลูกจ้าง', 'en' => 'Edit Employees', 'zh' => '编辑员工'],
        'update-progress-steps' => ['th' => 'ติ๊กความคืบหน้าขั้นตอน (Pre-Production/Workflow/มติลงทะเบียน/มติต่ออายุ)', 'en' => 'Update Progress Steps', 'zh' => '更新进度步骤'],
        'delete-employees' => ['th' => 'ลบลูกจ้าง (ลงถังขยะ)', 'en' => 'Delete Employees', 'zh' => '删除员工'],
        'terminate-employees' => ['th' => 'แจ้งออกลูกจ้าง', 'en' => 'Terminate Employees', 'zh' => '解雇员工'],
        'restore-employees' => ['th' => 'กู้คืนลูกจ้าง', 'en' => 'Restore Employees', 'zh' => '恢复员工'],
        'force-delete-employees' => ['th' => 'ลบลูกจ้างถาวร', 'en' => 'Force Delete Employees', 'zh' => '强制删除员工'],
        'view-agents' => ['th' => 'ดูข้อมูลเอเจนซี่', 'en' => 'View Agents', 'zh' => '查看中介'],
        'create-agents' => ['th' => 'สร้างเอเจนซี่', 'en' => 'Create Agents', 'zh' => '创建中介'],
        'edit-agents' => ['th' => 'แก้ไขเอเจนซี่', 'en' => 'Edit Agents', 'zh' => '编辑中介'],
        'delete-agents' => ['th' => 'ลบเอเจนซี่', 'en' => 'Delete Agents', 'zh' => '删除中介'],
        'restore-agents' => ['th' => 'กู้คืนเอเจนซี่', 'en' => 'Restore Agents', 'zh' => '恢复中介'],
        'force-delete-agents' => ['th' => 'ลบเอเจนซี่ถาวร', 'en' => 'Force Delete Agents', 'zh' => '强制删除中介'],
        'view-importers' => ['th' => 'ดูข้อมูลผู้นำเข้า', 'en' => 'View Importers', 'zh' => '查看进口商'],
        'create-importers' => ['th' => 'สร้างผู้นำเข้า', 'en' => 'Create Importers', 'zh' => '创建进口商'],
        'edit-importers' => ['th' => 'แก้ไขผู้นำเข้า', 'en' => 'Edit Importers', 'zh' => '编辑进口商'],
        'delete-importers' => ['th' => 'ลบผู้นำเข้า', 'en' => 'Delete Importers', 'zh' => '删除进口商'],
        'restore-importers' => ['th' => 'กู้คืนผู้นำเข้า', 'en' => 'Restore Importers', 'zh' => '恢复进口商'],
        'force-delete-importers' => ['th' => 'ลบผู้นำเข้าถาวร', 'en' => 'Force Delete Importers', 'zh' => '强制删除进口商'],
        'view-delegates' => ['th' => 'ดูข้อมูลผู้รับมอบ', 'en' => 'View Delegates', 'zh' => '查看代表'],
        'create-delegates' => ['th' => 'สร้างผู้รับมอบ', 'en' => 'Create Delegates', 'zh' => '创建代表'],
        'edit-delegates' => ['th' => 'แก้ไขผู้รับมอบ', 'en' => 'Edit Delegates', 'zh' => '编辑代表'],
        'delete-delegates' => ['th' => 'ลบผู้รับมอบ', 'en' => 'Delete Delegates', 'zh' => '删除代表'],
        'restore-delegates' => ['th' => 'กู้คืนผู้รับมอบ', 'en' => 'Restore Delegates', 'zh' => '恢复代表'],
        'force-delete-delegates' => ['th' => 'ลบผู้รับมอบถาวร', 'en' => 'Force Delete Delegates', 'zh' => '强制删除代表'],
        'view-addresses' => ['th' => 'ดูข้อมูลที่อยู่', 'en' => 'View Addresses', 'zh' => '查看地址'],
        'create-addresses' => ['th' => 'สร้างที่อยู่', 'en' => 'Create Addresses', 'zh' => '创建地址'],
        'edit-addresses' => ['th' => 'แก้ไขที่อยู่', 'en' => 'Edit Addresses', 'zh' => '编辑地址'],
        'delete-addresses' => ['th' => 'ลบที่อยู่', 'en' => 'Delete Addresses', 'zh' => '删除地址'],
        'restore-addresses' => ['th' => 'กู้คืนที่อยู่', 'en' => 'Restore Addresses', 'zh' => '恢复地址'],
        'force-delete-addresses' => ['th' => 'ลบที่อยู่ถาวร', 'en' => 'Force Delete Addresses', 'zh' => '强制删除地址'],
        'manage-tickets' => ['th' => 'จัดการตั๋วงาน (Job Tickets)', 'en' => 'Manage Job Tickets', 'zh' => '管理工单'],
        'cancel-notifications' => ['th' => 'ยกเลิกการแจ้งเตือน', 'en' => 'Cancel Notifications', 'zh' => '取消通知'],
        'renew-notifications' => ['th' => 'ต่ออายุจากแจ้งเตือน', 'en' => 'Renew via Notification', 'zh' => '通过通知续订'],
        'restore-notifications' => ['th' => 'กู้คืนการแจ้งเตือน', 'en' => 'Restore Notifications', 'zh' => '恢复通知'],
        'force-delete-notifications' => ['th' => 'ลบการแจ้งเตือนถาวร', 'en' => 'Force Delete Notifications', 'zh' => '强制删除通知'],
        'use-chat' => ['th' => 'ใช้งานแชท', 'en' => 'Use Chat', 'zh' => '使用聊天'],
        'view-finance' => ['th' => 'ดูข้อมูลการเงิน', 'en' => 'View Finance', 'zh' => '查看财务'],
        'manage-finance' => ['th' => 'จัดการการเงิน', 'en' => 'Manage Finance', 'zh' => '管理财务'],
        'view-pdf-templates' => ['th' => 'ดูเทมเพลต PDF', 'en' => 'View PDF Templates', 'zh' => '查看 PDF 模板'],
        'create-pdf-templates' => ['th' => 'สร้างเทมเพลต PDF', 'en' => 'Create PDF Templates', 'zh' => '创建 PDF 模板'],
        'edit-pdf-templates' => ['th' => 'แก้ไขเทมเพลต PDF', 'en' => 'Edit PDF Templates', 'zh' => '编辑 PDF 模板'],
        'delete-pdf-templates' => ['th' => 'ลบเทมเพลต PDF', 'en' => 'Delete PDF Templates', 'zh' => '删除 PDF 模板'],
        'view-labor-ledger' => ['th' => 'ดูสมุดบัญชี Pro Walker Labor', 'en' => 'View Labor Ledger', 'zh' => '查看劳工账簿'],
        'manage-labor-ledger' => ['th' => 'จัดการสมุดบัญชี Pro Walker Labor', 'en' => 'Manage Labor Ledger', 'zh' => '管理劳工账簿'],
        'approve-production' => ['th' => 'อนุมัติงาน Pre-Production', 'en' => 'Approve Production', 'zh' => '批准生产'],
        'manage-own-workflow' => ['th' => 'จัดการ Workflow ของตนเอง', 'en' => 'Manage Own Workflow', 'zh' => '管理自己的工作流程'],
        'move-attachments' => ['th' => 'โยกย้ายไฟล์แนบ (Move Attachment Files)', 'en' => 'Move Attachment Files', 'zh' => '移动附件文件'],
        'view-attachment-archive' => ['th' => 'ดูไฟล์เดิมที่ถูกแทนที่ (เก็บสำรอง 30 วัน)', 'en' => 'View replaced files (kept 30 days)', 'zh' => '查看被替换的旧文件（保留 30 天）'],
        // work expenses on job cards + expense claims (2026-11-27)
        'create-employee-expenses' => ['th' => 'บันทึกรายจ่ายในการ์ดงานลูกจ้าง', 'en' => 'Record work expenses on job cards', 'zh' => '在员工工作卡记录费用'],
        // given per user by a Super Admin — Admin too (2026-11-28)
        'manage-expense-claims' => ['th' => 'เจ้าหน้าที่การเงิน: ตั้งเบิก / บันทึกการอนุมัติจากเอกสารที่ผู้มีอำนาจเซ็น / จ่าย / ยกเลิกใบเบิก', 'en' => 'Finance officer: create claims / record an approval signed on paper / pay / cancel', 'zh' => '财务人员：创建报销 / 登记纸质签批 / 付款 / 取消'],
        // กล่องฝ่ายบัญชี: ใบเบิกที่ผู้มีอำนาจอนุมัติ/จ่ายเองออนไลน์ (2026-12-23) — ติ๊กให้รายคน
        'receive-expense-claim-updates' => ['th' => 'ฝ่ายบัญชี: รับแจ้งใบเบิกที่ผู้มีอำนาจอนุมัติ/จ่ายเองทางออนไลน์ แล้วกดเสร็จสิ้นเมื่อตรวจแล้ว', 'en' => 'Accounting: get notified of claims approved / paid online by an approver, and mark them done after checking', 'my' => 'စာရင်းကိုင်: အတည်ပြုသူက အွန်လိုင်းတွင် အတည်ပြု/ငွေပေးချေထားသော ငွေတောင်းခံလွှာများကို အသိပေးချက်ရယူပြီး စစ်ဆေးပြီးလျှင် ပြီးဆုံးကြောင်း မှတ်ရန်', 'zh' => '财务：接收审批人在线批准/付款的报销单通知，核对后标记完成'],
        'approve-expense-claims' => ['th' => 'ผู้มีอำนาจอนุมัติใบเบิก (อนุมัติในระบบได้โดยตรง)', 'en' => 'Authorised approver of expense claims (approves in the system)', 'zh' => '报销单审批人（在系统中直接批准）'],
        // "ไม่คิดค่าใช้จ่าย" — Super Admin has it; anyone else only when ticked (2026-11-30)
        'waive-charges' => ['th' => 'ไม่คิดค่าใช้จ่าย: ขอ / อนุมัติ (ต้องเป็นคนละคนกับผู้ขอ) / ยกเลิก', 'en' => 'No charge: request / approve (not your own request) / cancel', 'zh' => '不收费：申请 / 批准（不能批准自己的申请）/ 取消'],
        // review registration-cancelled employees and put them back in the Employees menu (2026-12-08)
        // AI assistant (floating button) — Super Admin has it; anyone else only when ticked (2026-12-09)
        'use-ai-assistant' => ['th' => 'ใช้ผู้ช่วย AI (ถามวิธีใช้โปรแกรม / ค้นและสรุปข้อมูลลูกจ้างตามสิทธิ์ของตัวเอง)', 'en' => 'Use the AI assistant (how-to questions / find and summarise workers within own access)', 'my' => 'AI အကူကို အသုံးပြုရန် (ပရိုဂရမ်အသုံးပြုနည်းမေးရန် / ကိုယ်ပိုင်ခွင့်ပြုချက်အတွင်း ဝန်ထမ်းများကို ရှာဖွေ၍ အကျဉ်းချုပ်ရန်)', 'zh' => '使用 AI 助手（询问程序用法 / 在自身权限内查找并汇总员工）'],
        'manage-registration-cancelled' => ['th' => 'ลูกจ้างที่ถูกยกเลิกในมติลงทะเบียน: ดูรายการ / คืนสู่เมนูข้อมูลลูกจ้าง', 'en' => 'Employees cancelled in Registration Resolution: view / return to the Employees menu', 'my' => 'မှတ်ပုံတင်ဆုံးဖြတ်ချက်တွင် ပယ်ဖျက်ထားသော ဝန်ထမ်းများ: ကြည့်ရန် / ဝန်ထမ်းမီနူးသို့ ပြန်ထည့်ရန်', 'zh' => '在注册决议中被取消的员工：查看 / 恢复到员工菜单'],
    ];

    public static function getLabel($permissionName)
    {
        $locale = App::getLocale();

        if (isset(self::$maps[$permissionName])) {
            return self::$maps[$permissionName][$locale] ?? self::$maps[$permissionName]['en'];
        }

        return ucwords(str_replace('-', ' ', $permissionName));
    }
}
