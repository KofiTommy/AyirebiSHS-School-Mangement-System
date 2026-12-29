<?php
include("check-login.php");
include_once("admin-home-utils.php");
include_once("student-chat-utils.php");
$_ShowHouseMasterLinks = false;
$_ShowSeniorHouseLinks = false;
$_ShowHodDashboard = false;
$_HomeLink = "index.php";
$_StudentChatEnabledForMenu = student_chat_is_enabled($con);
if(isset($_SESSION['ACCESSLEVEL'], $_SESSION['SYSTEMTYPE']) &&
   $_SESSION['ACCESSLEVEL'] === "user" &&
   $_SESSION['SYSTEMTYPE'] === "Teacher"){
    include_once("house-master-utils.php");
    include_once("class-teacher-utils.php");
    include_once("user-management-utils.php");
    include_once("department-result-workflow-utils.php");
    ensure_house_tables($con);
    ensure_class_teacher_table($con);
    drw_ensure_tables($con);
    $_HouseMasterSummary = house_master_get_teacher_role_summary($con, $_SESSION['USERID']);
    $_ShowHouseMasterLinks = !empty($_HouseMasterSummary['has_house_assignment']);
    $_ShowSeniorHouseLinks = !empty($_HouseMasterSummary['has_senior_assignment']);
    $_HouseMasterDashboardLabel = isset($_HouseMasterSummary['dashboard_label']) ? $_HouseMasterSummary['dashboard_label'] : "House Master Dashboard";
    $_TeacherExtraAccessLinks = um_teacher_extra_nav_links($con, $_SESSION['USERID']);
    $_ShowTeacherAttendanceLinks = class_teacher_has_any_assignment($con, $_SESSION['USERID']);
    $_ShowHodDashboard = !empty(drw_departments_for_hod($con, $_SESSION['USERID']));
}
if(!isset($_HouseMasterDashboardLabel)){
    $_HouseMasterDashboardLabel = "House Master Dashboard";
}
if(!isset($_TeacherExtraAccessLinks)){
    $_TeacherExtraAccessLinks = array();
}
if(!isset($_ShowTeacherAttendanceLinks)){
    $_ShowTeacherAttendanceLinks = false;
}
$_ShowExeatManagerLinks = $_ShowHouseMasterLinks || $_ShowSeniorHouseLinks;
if(isset($_SESSION['ACCESSLEVEL'], $_SESSION['SYSTEMTYPE'])){
    if($_SESSION['ACCESSLEVEL'] === "user" && $_SESSION['SYSTEMTYPE'] === "User"){
        $_HomeLink = "user.php";
    }
    elseif($_SESSION['ACCESSLEVEL'] === "user" && $_SESSION['SYSTEMTYPE'] === "Teacher"){
        $_HomeLink = "teacher-page.php";
    }
    elseif($_SESSION['ACCESSLEVEL'] === "user" && $_SESSION['SYSTEMTYPE'] === "Student"){
        $_HomeLink = "student-page.php";
    }
    elseif($_SESSION['ACCESSLEVEL'] === "user" && $_SESSION['SYSTEMTYPE'] === "Headmaster"){
        $_HomeLink = "headmaster-page.php";
    }
    elseif($_SESSION['ACCESSLEVEL'] === "user" && $_SESSION['SYSTEMTYPE'] === "AssistantHeadAcademic"){
        $_HomeLink = "assistant-head-academics-page.php";
    }
    elseif($_SESSION['ACCESSLEVEL'] === "user" && $_SESSION['SYSTEMTYPE'] === "AssistantHeadAdministration"){
        $_HomeLink = "assistant-head-administration-page.php";
    }
    elseif($_SESSION['ACCESSLEVEL'] === "user" && $_SESSION['SYSTEMTYPE'] === "Bursar"){
        $_HomeLink = "bursar-dashboard.php";
    }
    elseif($_SESSION['ACCESSLEVEL'] === "administrator"){
        $_HomeLink = admin_home_dashboard_url();
    }
}
$_ShowLiveUsersIndicator = false;
$_PendingDocumentReviews = 0;
if(um_is_admin_manager() && um_current_user_can_access_module($con, 'alumni_management')){
    require_once __DIR__.'/alumni-document-notifications.php';
    $_PendingDocumentReviews = ald_pending_review_count($con);
}
$_LiveUsersCount = 0;
if(isset($_SESSION['ACCESSLEVEL']) && $_SESSION['ACCESSLEVEL'] === "administrator"){
    $_ShowLiveUsersIndicator = true;
    if(function_exists('um_count_live_users')){
        $_LiveUsersCount = um_count_live_users($con, 5);
    }
}
?>
<html>

<style>
.top-actions.school-menu {
    --menu-base: #123f70;
    --menu-highlight: #176fb8;
    --menu-line: rgba(255,255,255,.25);
    display:flex;
    justify-content:flex-end;
    align-items:center;
    flex-wrap:wrap;
    gap:8px;
    width:100%;
    padding:8px 12px;
    background:var(--menu-base);
    color:white;
}
.header, .top-actions.school-menu {
    position:relative;
    z-index:999980;
    overflow:visible !important;
}
.header:has(> .school-menu) {
    margin-inline:0;
    background:#123f70;
}
.school-menu, .school-menu * { box-sizing:border-box; }
.school-menu .dropdownNew {
    position:relative;
    display:flex;
    align-items:stretch;
    flex:0 0 auto;
    z-index:999990;
}
.top-actions.school-menu .top-action-link,
.top-actions.school-menu .dropbtnNew,
.school-menu #account-actions-menu a,
.school-menu #account-actions-menu button {
    color:#fff !important;
    background:transparent !important;
    text-decoration:none;
    border:0;
    box-shadow:none;
    border-radius:8px;
    font:600 14px/1.35 system-ui,sans-serif;
    cursor:pointer;
}
.top-actions.school-menu .top-action-link,
.top-actions.school-menu .dropbtnNew {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
    min-height:44px;
    padding:9px 13px;
    border:1px solid var(--menu-line);
    touch-action:manipulation;
    text-align:center;
}
.top-actions.school-menu .top-action-indicator {cursor:default}
.school-menu .dropbtnNew {width:100%;appearance:none}
.top-actions.school-menu i, .top-actions.school-menu small,
.school-menu #account-actions-menu button * {color:inherit !important}
.school-menu i {font-size:16px}
.school-menu #account-actions-menu {
    display:none;
    position:absolute;
    top:100%;
    right:0;
    width:min(300px,90vw);
    max-height:calc(100vh - 88px);
    max-height:calc(100dvh - 88px);
    overflow:auto;
    z-index:999999;
    padding:7px;
    border:1px solid var(--menu-line);
    border-radius:12px;
    background:var(--menu-base) !important;
    box-shadow:0 16px 35px rgba(9,33,40,.26);
}
.school-menu #account-actions-menu a {
    display:block;
    padding:0;
}
.school-menu #account-actions-menu button {
    width:100%;
    min-height:44px;
    padding:10px 12px;
    text-align:left;
    font-size:13px;
    pointer-events:none;
    white-space:normal;
    overflow-wrap:anywhere;
}
.school-menu #account-actions-menu i {width:22px;text-align:center;margin-right:4px}
.top-actions.school-menu a.top-action-link:hover,
.top-actions.school-menu .dropdownNew:is(:hover,.is-open) .dropbtnNew,
.school-menu #account-actions-menu a:hover {
    background:var(--menu-highlight) !important;
}
.school-menu :is(a,button):focus-visible {outline:2px solid white;outline-offset:-3px}
/* Light cool colours: header buttons + dropdown */
.top-actions.school-menu .top-action-link,
.top-actions.school-menu .dropbtnNew {
    color:#0d4a56 !important;
    background:#e8f4fa !important;
    border-color:rgba(13,74,86,.18);
}
.top-actions.school-menu a.top-action-link:hover,
.top-actions.school-menu .dropdownNew:is(:hover,.is-open) .dropbtnNew {
    color:#0a3d47 !important;
    background:#d3eaf6 !important;
}
.school-menu #account-actions-menu {
    background:linear-gradient(180deg,#f4fafd 0%,#e7f3f9 100%) !important;
    border:1px solid #cfe6f0;
    border-top:3px solid #7fc4de;
    box-shadow:0 16px 35px rgba(9,33,40,.18);
}
.school-menu #account-actions-menu a,
.school-menu #account-actions-menu button {
    color:#0d4a56 !important;
}
.school-menu #account-actions-menu a:hover {
    background:#d3eaf6 !important;
}
/* Soft icon colours in dropdown */
.school-menu #account-actions-menu button i {color:#2e93bd !important}
.school-menu #account-actions-menu a:nth-child(3n+2) button i {color:#7c8fc4 !important}
.school-menu #account-actions-menu a:nth-child(3n+3) button i {color:#4fae9b !important}
.school-menu #account-actions-menu a:nth-child(n) button i.fa-power-off {color:#d98880 !important}
.school-menu :is(a,button):focus-visible {outline-color:#0d4a56}
.school-menu .dropdownNew.is-open #account-actions-menu {display:block}
@media (hover:hover) {
    .school-menu .dropdownNew:hover #account-actions-menu {display:block}
}
@media (max-width:820px) {
    .top-actions.school-menu {justify-content:flex-start;padding:8px}
    .school-menu .top-action-link, .school-menu .dropdownNew {flex:1 1 auto}
    .school-menu .dropdownNew.is-open #account-actions-menu {
        position:fixed;
        top:72px;
        left:8px;
        right:8px;
        width:auto;
        max-width:none;
        min-width:0;
        z-index:2147483000;
    }
}
</style>
</head>
<body>
	<div class="top-actions school-menu">

    <a class="top-action-link" href="<?php echo $_HomeLink; ?>" title="Click To Home Page">
      <i class="fa fa-home"></i> Home
    </a>
    <?php if($_PendingDocumentReviews > 0){ ?>
    <a class="top-action-link" href="alumni-document-admin.php?status=submitted" title="Alumni document requests awaiting your review">
        <i class="fa fa-bell" aria-hidden="true"></i> Document requests (<?php echo (int)$_PendingDocumentReviews; ?>)
    </a>
    <?php } ?>
    <?php if($_ShowLiveUsersIndicator){ ?>
    <span class="top-action-link top-action-indicator" id="top-live-users-indicator" title="Users active in the last 5 minutes">
      <i class="fa fa-signal"></i> Live Users: <strong id="top-live-users-count"><?php echo number_format((int)$_LiveUsersCount); ?></strong>
    </span>
    <?php } ?>
    <a class="top-action-link logout-link" href="logout.php" title="Click To Log Out">
      <i class="fa fa-power-off"></i> Logout
    </a>
	<div class="dropdownNew" data-menu-dropdown>
  <button type="button" class="dropbtnNew" aria-expanded="false" aria-haspopup="true" aria-controls="account-actions-menu">
    <i class="fa fa-bars"></i> Menu
  </button>
  <div class="dropdownNew-content" id="account-actions-menu">
  
    <?php
//include("check-login.php");
//session_start();
if($_SESSION['ACCESSLEVEL']=="user" && $_SESSION['SYSTEMTYPE']=="User")
{
  ?>
<div id="admin" align="left" style="margin-top:5px;">
<a href="edit-account.php"><button><i class="fa fa-user" style="color:brown"></i> Edit Profile</button></a>
<a href="viewusers.php"><button><i class="fa fa-user" style="color:royalblue"></i> View Teachers</button></a>
<a href="viewstudents.php"><button><i class="fa fa-user" style="color:royalblue"></i> View Students</button></a>
<a href="register-student.php"><button><i class="fa fa-user" style="color:royalblue"></i> Register Student</button></a>
<a href="register-teacher.php"><button><i class="fa fa-user" style="color:royalblue"></i> Register Teacher</button></a>

<a href="upload-register.php"><button><i class="fa fa-upload" style="color:blue"></i> Upload Registers</button></a>
<a href="logout.php"><button><i class="fa fa-power-off" style="color:red"></i> Logout </button></a>
</div>
<?php
}
elseif($_SESSION['ACCESSLEVEL']=="user" && $_SESSION['SYSTEMTYPE']=="Teacher"){
 ?>
<div id="admin" align="left" style="margin-top:5px;">
<a href="edit-account.php"><button><i class="fa fa-user" style="color:brown"></i> Edit Profile</button></a>
<a href="department-result-approval.php"><button><i class="fa fa-check-square-o" style="color:#0f766e"></i> <?php echo $_ShowHodDashboard ? 'HOD Result Approval' : 'Submit Results to HOD'; ?></button></a>
<?php
if($_ShowHouseMasterLinks){
?>
<a href="house-master-dashboard.php"><button><i class="fa fa-home" style="color:teal"></i> <?php echo htmlspecialchars($_HouseMasterDashboardLabel, ENT_QUOTES, "UTF-8"); ?></button></a>
<?php
}
if($_ShowExeatManagerLinks){
?>
<a href="house-master-exeat.php"><button><i class="fa fa-check" style="color:teal"></i> House Exeat Management</button></a>
<?php
}
if($_ShowSeniorHouseLinks){
?>
<a href="senior-house-dashboard.php"><button><i class="fa fa-dashboard" style="color:teal"></i> Senior House Dashboard</button></a>
<?php
}
?>
<a href="lesson-timetable-report.php"><button><i class="fa fa-calendar" style="color:#0f766e"></i> Lesson Timetable</button></a>
<a href="teacher-course-registration.php"><button><i class="fa fa-list-alt" style="color:#1d4ed8"></i> Course Registration</button></a>
<a href="online-voting.php"><button><i class="fa fa-trophy" style="color:#d97706"></i> Online Voting</button></a>
<?php if($_ShowTeacherAttendanceLinks){ ?>
<a href="student-attendance.php"><button><i class="fa fa-check-square-o" style="color:#0f766e"></i> Student Attendance</button></a>
<a href="student-attendance-report.php"><button><i class="fa fa-bar-chart" style="color:#0f766e"></i> Attendance Summary</button></a>
<?php } ?>
<?php
if(!empty($_TeacherExtraAccessLinks)){
    foreach($_TeacherExtraAccessLinks as $_ExtraLink){
?>
<a href="<?php echo htmlspecialchars($_ExtraLink['href'], ENT_QUOTES, 'UTF-8'); ?>"><button><i class="fa <?php echo htmlspecialchars($_ExtraLink['icon'], ENT_QUOTES, 'UTF-8'); ?>" style="color:#1d4ed8"></i> <?php echo htmlspecialchars($_ExtraLink['label'], ENT_QUOTES, 'UTF-8'); ?></button></a>
<?php
    }
}
?>
<a href="logout.php"><button><i class="fa fa-power-off" style="color:red"></i> Logout </button></a>
</div>
<?php
}

elseif($_SESSION['ACCESSLEVEL']=="user" && $_SESSION['SYSTEMTYPE']=="Student"){
 ?>
<div id="admin" align="left" style="margin-top:5px;">
<a href="edit-account.php"><button><i class="fa fa-user" style="color:brown"></i> Edit Profile</button></a>
<a href="individual-terminal-report.php"><button><i class="fa fa-book" style="color:#2563eb"></i> Terminal Report</button></a>
<a href="account-statements.php"><button><i class="fa fa-money" style="color:#16a34a"></i> Account Statement</button></a>
<a href="examinationtimetablereport.php"><button><i class="fa fa-calendar" style="color:#7c3aed"></i> Exam Timetable</button></a>
<a href="lesson-timetable-report.php"><button><i class="fa fa-clock-o" style="color:#0f766e"></i> Lesson Timetable</button></a>
<a href="student-course-registration.php"><button><i class="fa fa-list-alt" style="color:#1d4ed8"></i> Course Registration</button></a>
<a href="student-attendance-report.php"><button><i class="fa fa-bar-chart" style="color:#0f766e"></i> My Attendance</button></a>
<a href="online-voting.php"><button><i class="fa fa-trophy" style="color:#d97706"></i> Online Voting</button></a>
<a href="messages.php"><button><i class="fa fa-comments" style="color:#ea580c"></i> Message Box</button></a>
<?php if($_StudentChatEnabledForMenu){ ?>
<a href="student-chat.php"><button><i class="fa fa-user-plus" style="color:#0f766e"></i> Student Chat</button></a>
<?php } ?>
<a href="student-exeat-request.php"><button><i class="fa fa-file" style="color:teal"></i> Request Exeat</button></a>
<a href="logout.php"><button><i class="fa fa-power-off" style="color:red"></i> Logout </button></a>
</div>
<?php
}

elseif($_SESSION['ACCESSLEVEL']=="user" && $_SESSION['SYSTEMTYPE']=="Headmaster"){
 ?>
<div id="admin" align="left" style="margin-top:5px;">
<a href="edit-account.php"><button><i class="fa fa-user" style="color:brown"></i> Edit Profile</button></a>
<a href="student-history.php"><button><i class="fa fa-history" style="color:#0f766e"></i> Student Transcript</button></a>
<a href="viewstudents.php"><button><i class="fa fa-graduation-cap" style="color:#1d4ed8"></i> View Students</button></a>
<a href="continuing-students.php"><button><i class="fa fa-users" style="color:#2563eb"></i> Continuing Students</button></a>
<a href="viewusers.php"><button><i class="fa fa-users" style="color:#1d4ed8"></i> Teachers List</button></a>
<a href="duty-roster.php"><button><i class="fa fa-calendar-check-o" style="color:#0f766e"></i> Teacher On Duty</button></a>
<a href="senior-house-dashboard.php"><button><i class="fa fa-shield" style="color:#0f766e"></i> Senior House Overview</button></a>
<a href="student-attendance-report.php"><button><i class="fa fa-bar-chart" style="color:#0f766e"></i> Attendance Summary</button></a>
<a href="terminal-report.php"><button><i class="fa fa-file-text-o" style="color:#d97706"></i> Examination Report</button></a>
<a href="internal-exam-analysis.php"><button><i class="fa fa-bar-chart" style="color:#0f766e"></i> Internal Exams Analysis</button></a>
<a href="waec-analysis.php"><button><i class="fa fa-line-chart" style="color:#1d4ed8"></i> WAEC Analysis</button></a>
<a href="lesson-timetable-report.php"><button><i class="fa fa-calendar" style="color:#0f766e"></i> Lesson Timetable</button></a>
<a href="online-admission-admin.php"><button><i class="fa fa-globe" style="color:#0ea5e9"></i> Online Admission</button></a>
<a href="messages.php"><button><i class="fa fa-comments" style="color:#ea580c"></i> Message Box</button></a>
<a href="notification.php"><button><i class="fa fa-bullhorn" style="color:#b45309"></i> Send Notification</button></a>
<a href="logout.php"><button><i class="fa fa-power-off" style="color:red"></i> Logout </button></a>
</div>
<?php
}

elseif($_SESSION['ACCESSLEVEL']=="user" && $_SESSION['SYSTEMTYPE']=="AssistantHeadAcademic"){
 ?>
<div id="admin" align="left" style="margin-top:5px;">
<a href="edit-account.php"><button><i class="fa fa-user" style="color:brown"></i> Edit Profile</button></a>
<a href="student-history.php"><button><i class="fa fa-history" style="color:#0f766e"></i> Student Transcript</button></a>
<a href="continuing-students.php"><button><i class="fa fa-users" style="color:#2563eb"></i> Continuing Students</button></a>
<a href="promotion-center.php"><button><i class="fa fa-level-up" style="color:#2563eb"></i> Promotion Center</button></a>
<a href="view-class-registry.php"><button><i class="fa fa-folder-open" style="color:#1d4ed8"></i> View Class Registry</button></a>
<a href="subject-classification.php"><button><i class="fa fa-book" style="color:#0f766e"></i> Subject Classification</button></a>
<a href="subject-assignment.php"><button><i class="fa fa-plus" style="color:#1d4ed8"></i> Subject Assignment</button></a>
<a href="view-all-subject-assigned.php"><button><i class="fa fa-book" style="color:#0f766e"></i> Assigned Subjects</button></a>
<a href="class-teacher-assignment.php"><button><i class="fa fa-users" style="color:#0f766e"></i> Class Teacher Assignment</button></a>
<a href="student-attendance-report.php"><button><i class="fa fa-bar-chart" style="color:#0f766e"></i> Attendance Summary</button></a>
<a href="terminal-report.php"><button><i class="fa fa-file-text-o" style="color:#d97706"></i> Examination Report</button></a>
<a href="report-approval-board.php"><button><i class="fa fa-check-circle" style="color:#0f766e"></i> Report Approval</button></a>
<a href="department-management.php"><button><i class="fa fa-sitemap" style="color:#7c3aed"></i> Departments & HOD Setup</button></a>
<a href="department-team-management.php"><button><i class="fa fa-users" style="color:#7c3aed"></i> Manage Department Teams</button></a>
<a href="department-bulk-assignment.php"><button><i class="fa fa-list-check" style="color:#7c3aed"></i> Bulk Department Assignment</button></a>
<a href="transport-management.php"><button><i class="fa fa-bus" style="color:#0f766e"></i> Transport Management</button></a>
<a href="transport-student-assignment.php"><button><i class="fa fa-map-marker" style="color:#0f766e"></i> Student Transport Assignment</button></a>
<a href="department-result-approval.php"><button><i class="fa fa-check-square-o" style="color:#0f766e"></i> Department Result Approval</button></a>
<a href="internal-exam-analysis.php"><button><i class="fa fa-bar-chart" style="color:#0f766e"></i> Internal Exams Analysis</button></a>
<a href="waec-analysis.php"><button><i class="fa fa-line-chart" style="color:#1d4ed8"></i> WAEC Analysis</button></a>
<a href="lesson-timetable-report.php"><button><i class="fa fa-calendar" style="color:#0f766e"></i> Lesson Timetable</button></a>
<a href="examinationtimetablereport.php"><button><i class="fa fa-book" style="color:#7c3aed"></i> Exam Time Table Report</button></a>
<a href="course-registration-admin.php"><button><i class="fa fa-list-alt" style="color:#1d4ed8"></i> Course Registration</button></a>
<a href="messages.php"><button><i class="fa fa-comments" style="color:#ea580c"></i> Message Box</button></a>
<a href="notification.php"><button><i class="fa fa-bullhorn" style="color:#b45309"></i> Send Notification</button></a>
<a href="logout.php"><button><i class="fa fa-power-off" style="color:red"></i> Logout </button></a>
</div>
<?php
}

elseif($_SESSION['ACCESSLEVEL']=="administrator" && $_SESSION['SYSTEMTYPE']=="normal_user"){
 ?>
<div id="admin" align="left" style="margin-top:5px;">
<a href="edit-account.php"><button><i class="fa fa-user" style="color:brown"></i> Edit Profile</button></a>
<a href="user-management.php"><button><i class="fa fa-users" style="color:#1d4ed8"></i> User Management</button></a>
<a href="user-visit-history.php"><button><i class="fa fa-clock-o" style="color:#0f766e"></i> User Visit History</button></a>
<a href="register-student.php"><button><i class="fa fa-user" style="color:royalblue"></i> Register Student</button></a>
<a href="register-teacher.php"><button><i class="fa fa-user" style="color:royalblue"></i> Register Teacher</button></a>
<a href="class-teacher-assignment.php"><button><i class="fa fa-plus" style="color:teal"></i> Class Teacher Assignment</button></a>
<a href="student-attendance.php"><button><i class="fa fa-check-square-o" style="color:#0f766e"></i> Student Attendance</button></a>
<a href="student-attendance-report.php"><button><i class="fa fa-bar-chart" style="color:#0f766e"></i> Attendance Summary</button></a>
<a href="duty-roster.php"><button><i class="fa fa-calendar-check-o" style="color:#0f766e"></i> Duty Roster</button></a>
<a href="academic-plan.php"><button><i class="fa fa-map-signs" style="color:#0f766e"></i> Academic Plan</button></a>
<a href="alumni-hub.php"><button><i class="fa fa-graduation-cap" style="color:#b45309"></i> Alumni Hub</button></a>
<a href="lesson-timetable.php"><button><i class="fa fa-calendar" style="color:#0f766e"></i> Lesson Timetable Entry</button></a>
<a href="lesson-timetable-report.php"><button><i class="fa fa-book" style="color:#0f766e"></i> Lesson Timetable Report</button></a>
<a href="course-registration-admin.php"><button><i class="fa fa-list-alt" style="color:#1d4ed8"></i> Course Registration</button></a>
<a href="report-approval-board.php"><button><i class="fa fa-check-circle" style="color:#0f766e"></i> Report Approval</button></a>
<a href="department-management.php"><button><i class="fa fa-sitemap" style="color:#7c3aed"></i> Departments & HOD Setup</button></a>
<a href="department-team-management.php"><button><i class="fa fa-users" style="color:#7c3aed"></i> Manage Department Teams</button></a>
<a href="department-bulk-assignment.php"><button><i class="fa fa-list-check" style="color:#7c3aed"></i> Bulk Department Assignment</button></a>
<a href="transport-management.php"><button><i class="fa fa-bus" style="color:#0f766e"></i> Transport Management</button></a>
<a href="transport-student-assignment.php"><button><i class="fa fa-map-marker" style="color:#0f766e"></i> Student Transport Assignment</button></a>
<a href="department-result-approval.php"><button><i class="fa fa-check-square-o" style="color:#0f766e"></i> Department Result Approval</button></a>
<a href="online-admission-admin.php"><button><i class="fa fa-globe" style="color:#0ea5e9"></i> Online Admission</button></a>
<a href="online-voting-admin.php"><button><i class="fa fa-trophy" style="color:#d97706"></i> Online Voting</button></a>
<a href="student-chat-monitor.php"><button><i class="fa fa-eye" style="color:#0f766e"></i> Student Chat Monitor</button></a>
<a href="student-chat-settings.php"><button><i class="fa fa-sliders" style="color:#0f766e"></i> Student Chat Control</button></a>
<a href="payments.php"><button><i class="fa fa-credit-card" style="color:#16a34a"></i> Payments</button></a>
<a href="teacher-billing-assignment.php"><button><i class="fa fa-users" style="color:#16a34a"></i> Teacher Billing Assignment</button></a>
<a href="house-entry.php"><button><i class="fa fa-home" style="color:teal"></i> House Entry</button></a>
<a href="house-master-assignment.php"><button><i class="fa fa-plus" style="color:teal"></i> House Master Assignment</button></a>
<a href="student-house-assignment.php"><button><i class="fa fa-users" style="color:teal"></i> Student House Assignment</button></a>
<a href="senior-house-assignment.php"><button><i class="fa fa-star" style="color:teal"></i> Senior House Assignment</button></a>
<a href="senior-house-dashboard.php"><button><i class="fa fa-dashboard" style="color:teal"></i> Senior House Dashboard</button></a>


<a href="upload-register.php"><button><i class="fa fa-upload" style="color:blue"></i> Upload Registers</button></a>
<a href="waec-analysis.php"><button><i class="fa fa-line-chart" style="color:teal"></i> WAEC Analysis</button></a>

<a href="viewusers.php"><button><i class="fa fa-user" style="color:royalblue"></i> View Teachers</button></a>
<a href="viewstudents.php"><button><i class="fa fa-user" style="color:royalblue"></i> View Students</button></a>
<!--<a href="backup_db.php"><button class="btn-menu"><i class="fa fa-book" style="color:royalblue"></i> Backup </button></a>-->
<a href="logout.php"><button><i class="fa fa-power-off" style="color:red"></i> Logout </button></a>
</div>
<?php
}
elseif($_SESSION['ACCESSLEVEL']=="administrator" && $_SESSION['SYSTEMTYPE']=="super_user"){
 ?>
<div id="admin" align="left" style="margin-top:5px;">
<a href="edit-account.php"><button><i class="fa fa-user" style="color:brown"></i> Edit Profile</button></a>
<a href="user-management.php"><button ><i class="fa fa-users" style="color:#1d4ed8"></i> User Management</button></a>
<a href="user-visit-history.php"><button><i class="fa fa-clock-o" style="color:#0f766e"></i> User Visit History</button></a>
<a href="register-student.php"><button><i class="fa fa-user" style="color:royalblue"></i> Register Student</button></a>
<a href="register-teacher.php"><button><i class="fa fa-user" style="color:royalblue"></i> Register Teacher</button></a>
<a href="class-teacher-assignment.php"><button><i class="fa fa-plus" style="color:teal"></i> Class Teacher Assignment</button></a>
<a href="student-attendance.php"><button><i class="fa fa-check-square-o" style="color:#0f766e"></i> Student Attendance</button></a>
<a href="student-attendance-report.php"><button><i class="fa fa-bar-chart" style="color:#0f766e"></i> Attendance Summary</button></a>
<a href="duty-roster.php"><button><i class="fa fa-calendar-check-o" style="color:#0f766e"></i> Duty Roster</button></a>
<a href="academic-plan.php"><button><i class="fa fa-map-signs" style="color:#0f766e"></i> Academic Plan</button></a>
<a href="alumni-hub.php"><button><i class="fa fa-graduation-cap" style="color:#b45309"></i> Alumni Hub</button></a>
<a href="lesson-timetable.php"><button><i class="fa fa-calendar" style="color:#0f766e"></i> Lesson Timetable Entry</button></a>
<a href="lesson-timetable-report.php"><button><i class="fa fa-book" style="color:#0f766e"></i> Lesson Timetable Report</button></a>
<a href="course-registration-admin.php"><button><i class="fa fa-list-alt" style="color:#1d4ed8"></i> Course Registration</button></a>
<a href="report-approval-board.php"><button><i class="fa fa-check-circle" style="color:#0f766e"></i> Report Approval</button></a>
<a href="online-admission-admin.php"><button><i class="fa fa-globe" style="color:#0ea5e9"></i> Online Admission</button></a>
<a href="online-voting-admin.php"><button><i class="fa fa-trophy" style="color:#d97706"></i> Online Voting</button></a>
<a href="student-chat-monitor.php"><button><i class="fa fa-eye" style="color:#0f766e"></i> Student Chat Monitor</button></a>
<a href="student-chat-settings.php"><button><i class="fa fa-sliders" style="color:#0f766e"></i> Student Chat Control</button></a>
<a href="payments.php"><button><i class="fa fa-credit-card" style="color:#16a34a"></i> Payments</button></a>
<a href="teacher-billing-assignment.php"><button><i class="fa fa-users" style="color:#16a34a"></i> Teacher Billing Assignment</button></a>
<a href="house-entry.php"><button><i class="fa fa-home" style="color:teal"></i> House Entry</button></a>
<a href="house-master-assignment.php"><button><i class="fa fa-plus" style="color:teal"></i> House Master Assignment</button></a>
<a href="student-house-assignment.php"><button><i class="fa fa-users" style="color:teal"></i> Student House Assignment</button></a>
<a href="senior-house-assignment.php"><button><i class="fa fa-star" style="color:teal"></i> Senior House Assignment</button></a>
<a href="senior-house-dashboard.php"><button><i class="fa fa-dashboard" style="color:teal"></i> Senior House Dashboard</button></a>

<a href="upload-register.php"><button><i class="fa fa-upload" style="color:blue"></i> Upload Registers</button></a>
<a href="waec-analysis.php"><button><i class="fa fa-line-chart" style="color:teal"></i> WAEC Analysis</button></a>

<a href="viewusers.php"><button><i class="fa fa-user" style="color:brown"></i> View Teachers</button></a>
<a href="viewstudents.php"><button><i class="fa fa-user" style="color:maroon"></i> View Students</button></a>
<a href="backup_db.php"><button><i class="fa fa-book" style="color:green"></i> Backup </button></a>
<a href="generateapikey.php"><button><i class="fa fa-book" style="color:green"></i> API KEY </button></a>

<a href="logout.php"><button><i class="fa fa-power-off" style="color:red"></i> Logout </button></a>
</div>
<?php
}
?>
</div>
</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var dropdown = document.querySelector('[data-menu-dropdown]');
    if (!dropdown) {
        return;
    }

    var toggleButton = dropdown.querySelector('.dropbtnNew');

    function closeDropdown() {
        dropdown.classList.remove('is-open');
        toggleButton.setAttribute('aria-expanded', 'false');
    }

    toggleButton.addEventListener('click', function (event) {
        event.preventDefault();
        event.stopPropagation();

        var isOpen = dropdown.classList.toggle('is-open');
        toggleButton.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    document.addEventListener('click', function (event) {
        if (!dropdown.contains(event.target)) {
            closeDropdown();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDropdown();
        }
    });

    function startActivityHeartbeat() {
        var liveUsersNode = document.getElementById('top-live-users-count');
        var endpoint = 'user-activity-heartbeat.php';
        var isRunning = false;

        function heartbeat() {
            if (isRunning) {
                return;
            }
            isRunning = true;
            fetch(endpoint, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(function (response) {
                if (!response.ok) {
                    throw new Error('heartbeat failed');
                }
                return response.json();
            }).then(function (payload) {
                if (liveUsersNode && payload && typeof payload.live_users !== 'undefined') {
                    liveUsersNode.textContent = payload.live_users;
                }
            }).catch(function () {
                // Keep the menu quiet if the heartbeat cannot complete.
            }).finally(function () {
                isRunning = false;
            });
        }

        heartbeat();
        window.setInterval(heartbeat, 60000);
    }

    startActivityHeartbeat();
});
</script>
</body>
</html>
