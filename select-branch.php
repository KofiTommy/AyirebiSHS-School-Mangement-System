<?php
session_start();
include("dbstring.php");
if(!isset($_SESSION['Message'])){
    $_SESSION['Message'] = "";
}

function branch_esc($value){
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function branch_image_src($filename){
    $filename = trim((string)$filename);
    if($filename === ""){
        return "images/nexgen-logo.png";
    }
    return "images/logo/".rawurlencode($filename);
}

$_SubBranchId = isset($_POST['subbranchid']) ? $_POST['subbranchid'] : "";
if(isset($_POST['button_update_sublogo'])){
    $_Filename = isset($_FILES["logo"]["name"]) ? $_FILES["logo"]["name"] : "";
    $_Image = isset($_FILES["logo"]["tmp_name"]) ? $_FILES["logo"]["tmp_name"] : "";
    $_Destination = "images/logo";

    if($_Filename !== "" && !file_exists($_Destination."/".$_Filename)){
        move_uploaded_file($_Image, $_Destination."/".$_Filename);
    }

    if($_Filename !== "" && file_exists($_Destination."/".$_Filename)){
        $_SQL_2 = mysqli_query($con, "UPDATE tblsubbranch SET logo='$_Filename' WHERE subbranchid='$_SubBranchId'");
        if($_SQL_2){
            header("location:select-branch.php");
            exit();
        }
    }
}

$_BranchId = isset($_POST['branchid']) ? $_POST['branchid'] : "";
$_Initials = isset($_POST['initials']) ? $_POST['initials'] : "";
if(isset($_POST['button_update_logo'])){
    $_Filename = isset($_FILES["logo"]["name"]) ? $_FILES["logo"]["name"] : "";
    $_Image = isset($_FILES["logo"]["tmp_name"]) ? $_FILES["logo"]["tmp_name"] : "";
    $_Destination = "images/logo";

    if($_Filename !== "" && !file_exists($_Destination."/".$_Filename)){
        move_uploaded_file($_Image, $_Destination."/".$_Filename);
    }

    if($_Filename !== "" && file_exists($_Destination."/".$_Filename)){
        $_SQL_2 = mysqli_query($con, "UPDATE tblbranch SET logo='$_Filename' WHERE branchid='$_BranchId'");
        if($_SQL_2){
            header("location:select-branch.php");
            exit();
        }
    }
}

$_Update_CompanyId = isset($_POST['update_companyid']) ? $_POST['update_companyid'] : "";
if(isset($_POST["button_update"])){
    include("code.php");
    $_Filename = isset($_FILES["backgroundphoto"]["name"]) ? $_FILES["backgroundphoto"]["name"] : "";
    $_Image = isset($_FILES["backgroundphoto"]["tmp_name"]) ? $_FILES["backgroundphoto"]["tmp_name"] : "";
    $_Destination = "images/logo";

    if($_Filename !== "" && !file_exists($_Destination."/".$_Filename)){
        move_uploaded_file($_Image, $_Destination."/".$_Filename);
    }

    if($_Filename !== "" && file_exists($_Destination."/".$_Filename)){
        $sql2 = "UPDATE tblcompany SET backgroundphoto='$_Filename' WHERE companyid='$_Update_CompanyId'";
        if(!mysqli_query($con, $sql2)){
            die('Error:' . mysqli_error($con));
        } else {
            header("location:select-branch.php");
            exit();
        }
    }
}

if(isset($_GET['select_branch_id'])){
    $_SESSION['BRANCHID'] = $_GET['select_branch_id'];
    if($_SESSION["BRANCHID"] != ""){
        header("location:executive-dashboard.php");
        exit();
    }
}

include("check-login.php");
if(!$_SESSION["AUDITDATE"]){
    header("location:auditdatealert.php");
    exit();
}

$currentUserName = "";
if(isset($_SESSION['FULLNAME']) && trim((string)$_SESSION['FULLNAME']) !== ""){
    $currentUserName = trim((string)$_SESSION['FULLNAME']);
} elseif(isset($_SESSION['USERNAME']) && trim((string)$_SESSION['USERNAME']) !== ""){
    $currentUserName = trim((string)$_SESSION['USERNAME']);
}

$companies = array();
$branchTotal = 0;
if(isset($_SESSION['SYSTEMTYPE']) && $_SESSION['SYSTEMTYPE'] === "normal_user" && isset($_SESSION['COMPANY'])){
    $companyIdEsc = mysqli_real_escape_string($con, (string)$_SESSION['COMPANY']);
    $_SQL = mysqli_query($con, "SELECT * FROM tblcompany WHERE companyid='$companyIdEsc'");
    if($_SQL){
        while($row_c = mysqli_fetch_array($_SQL, MYSQLI_ASSOC)){
            $row_c['branches'] = array();
            $companyIdRowEsc = mysqli_real_escape_string($con, (string)$row_c['companyid']);
            $sql1 = "SELECT br.initials, br.branchid, br.companyid, cp.fullname, br.address, br.location, br.telephone1, br.telephone2, br.status, br.logo
                FROM tblbranch br
                INNER JOIN tblcompany cp ON br.companyid=cp.companyid
                WHERE cp.companyid='$companyIdRowEsc'
                ORDER BY cp.fullname ASC, br.location ASC";
            $result = mysqli_query($con, $sql1);
            if($result){
                while($row = mysqli_fetch_array($result, MYSQLI_ASSOC)){
                    $row_c['branches'][] = $row;
                    $branchTotal++;
                }
            }
            $row_c['branch_count'] = count($row_c['branches']);
            $companies[] = $row_c;
        }
    }
}
$companyCount = count($companies);

include("validation/header.php");
?>
<html>
<head>
<?php include("title.php"); ?>
<?php include("links.php"); ?>
<link rel="stylesheet" type="text/css" href="css/select-branch.css">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>
var rnd;
function getStaffId()
{
rnd=Math.floor( Math.random()*100000000);
document.getElementById("staff-id").value=rnd;
}
</script>
</head>
<body class="branch-page" onload="idleLogout()">
<a class="branch-skip-link" href="#branch-workspaces">Skip to branch selection</a>
<header class="branch-topbar">
    <div class="branch-topbar__inner">
        <a class="branch-brand" href="executive-dashboard.php" aria-label="LiveCampus executive dashboard">
            <span class="branch-brand__mark">
                <img src="images/LiveCampus-illustration.png?v=3" alt="">
            </span>
            <span class="branch-brand__copy">
                <strong>LiveCampus</strong>
                <small>Branch workspace</small>
            </span>
        </a>

        <div class="branch-topbar__meta">
            <span class="branch-meta-pill">
                <i class="fa fa-calendar-check-o" aria-hidden="true"></i>
                <span>Audit date <strong><?php echo branch_esc($_SESSION["AUDITDATE"]); ?></strong></span>
            </span>
            <?php if($currentUserName !== ""){ ?>
            <span class="branch-user"><i class="fa fa-user-circle-o" aria-hidden="true"></i> <?php echo branch_esc($currentUserName); ?></span>
            <?php } ?>
            <form method="post" action="logout.php" class="branch-logout-form">
                <button class="branch-logout-btn" type="submit">
                    <i class="fa fa-sign-out" aria-hidden="true"></i> Log out
                </button>
            </form>
        </div>
    </div>
</header>

<main class="branch-shell">
    <section class="branch-hero" aria-labelledby="branch-page-title">
        <div class="branch-hero__copy">
            <span class="branch-kicker">Your campuses, one account</span>
            <h1 id="branch-page-title">Where would you like to work today?</h1>
            <p>Select a branch to open its dashboard. You can also manage each branch&rsquo;s logo and company background without leaving this page.</p>
            <a class="branch-hero__link" href="#branch-workspaces">Choose a branch <i class="fa fa-arrow-down" aria-hidden="true"></i></a>
        </div>

        <div class="branch-overview" aria-label="Workspace overview">
            <span class="branch-overview__label">Workspace overview</span>
            <div class="branch-overview__grid">
                <div class="branch-stat">
                    <span>Companies</span>
                    <strong><?php echo (int)$companyCount; ?></strong>
                </div>
                <div class="branch-stat">
                    <span>Branches</span>
                    <strong><?php echo (int)$branchTotal; ?></strong>
                </div>
                <div class="branch-stat branch-stat--wide">
                    <span>Current company</span>
                    <strong><?php echo branch_esc(isset($_SESSION['COMPANY']) ? $_SESSION['COMPANY'] : "-"); ?></strong>
                </div>
            </div>
            <p><i class="fa fa-shield" aria-hidden="true"></i> You&rsquo;ll only see branches available to your account.</p>
        </div>
    </section>

    <?php if(trim((string)$_SESSION['Message']) !== ""){ ?>
    <div class="branch-alert"><?php echo $_SESSION['Message']; ?></div>
    <?php $_SESSION['Message'] = ""; ?>
    <?php } ?>

    <section class="branch-workspaces" id="branch-workspaces" aria-labelledby="branch-workspaces-title">
        <header class="branch-section-heading">
            <div>
                <span class="branch-section-heading__eyebrow">Your organisations</span>
                <h2 id="branch-workspaces-title">Select a workspace</h2>
                <p>Open a branch to continue to its executive dashboard.</p>
            </div>
            <span class="branch-section-heading__count"><?php echo (int)$branchTotal; ?> available</span>
        </header>

    <?php if(isset($_SESSION['SYSTEMTYPE']) && $_SESSION['SYSTEMTYPE'] === "normal_user"){ ?>
        <?php if($companyCount > 0){ ?>
            <?php foreach($companies as $companyIndex => $company){ ?>
            <section class="branch-company" aria-labelledby="branch-company-<?php echo (int)$companyIndex; ?>">
                <div class="branch-company__header">
                    <div class="branch-company__identity">
                        <div class="branch-company__preview">
                            <img src="<?php echo branch_esc(branch_image_src(isset($company['backgroundphoto']) ? $company['backgroundphoto'] : "")); ?>" alt="">
                        </div>
                        <div>
                            <span class="branch-company__eyebrow">Company workspace</span>
                            <h3 id="branch-company-<?php echo (int)$companyIndex; ?>"><?php echo branch_esc($company['fullname']); ?></h3>
                            <p>ID <?php echo branch_esc($company['companyid']); ?> <span aria-hidden="true">&middot;</span> <?php echo (int)$company['branch_count']; ?> <?php echo (int)$company['branch_count'] === 1 ? "branch" : "branches"; ?></p>
                        </div>
                    </div>

                    <details class="branch-branding">
                        <summary>
                            <span><i class="fa fa-picture-o" aria-hidden="true"></i> Company branding</span>
                            <span class="branch-branding__action">Update background <i class="fa fa-chevron-down" aria-hidden="true"></i></span>
                        </summary>
                        <form method="post" action="select-branch.php" enctype="multipart/form-data" class="branch-upload-form">
                            <input type="hidden" name="update_companyid" value="<?php echo branch_esc($company['companyid']); ?>">
                            <label for="company-background-<?php echo (int)$companyIndex; ?>">Choose a new background image</label>
                            <div class="branch-upload-row">
                                <input class="branch-file-input" id="company-background-<?php echo (int)$companyIndex; ?>" type="file" name="backgroundphoto" accept="image/*" required>
                                <button class="branch-primary-btn" type="submit" name="button_update">
                                    <i class="fa fa-upload" aria-hidden="true"></i> Upload background
                                </button>
                            </div>
                        </form>
                    </details>
                </div>

                <?php if($company['branch_count'] > 0){ ?>
                <div class="branch-grid">
                    <?php foreach($company['branches'] as $index => $branch){ ?>
                    <?php
                    $status = strtolower(trim((string)$branch['status']));
                    $statusClass = ($status === "active") ? "branch-status--active" : "branch-status--inactive";
                    $branchName = trim((string)$branch['location']) !== "" ? $branch['location'] : "Unnamed Branch";
                    ?>
                    <article class="branch-card">
                        <div class="branch-card__header">
                            <div class="branch-logo-preview">
                                <img src="<?php echo branch_esc(branch_image_src(isset($branch['logo']) ? $branch['logo'] : "")); ?>" alt="<?php echo branch_esc($branchName); ?> logo">
                            </div>
                            <span class="branch-status <?php echo $statusClass; ?>">
                                <i class="fa fa-circle" aria-hidden="true"></i>
                                <?php echo branch_esc($status === "" ? "Unknown" : ucfirst($status)); ?>
                            </span>
                        </div>

                        <div class="branch-card__title">
                            <h4><?php echo branch_esc($branchName); ?></h4>
                            <p class="branch-card__id">Branch ID <?php echo branch_esc($branch['branchid']); ?></p>
                        </div>

                        <dl class="branch-details">
                            <div class="branch-detail">
                                <dt><i class="fa fa-map-marker" aria-hidden="true"></i> Address</dt>
                                <dd><?php echo branch_esc(trim((string)$branch['address']) !== "" ? $branch['address'] : "Not provided"); ?></dd>
                            </div>
                            <div class="branch-detail">
                                <dt><i class="fa fa-phone" aria-hidden="true"></i> Primary phone</dt>
                                <dd><?php echo branch_esc(trim((string)$branch['telephone1']) !== "" ? $branch['telephone1'] : "Not provided"); ?></dd>
                            </div>
                            <div class="branch-detail">
                                <dt><i class="fa fa-phone-square" aria-hidden="true"></i> Alternate phone</dt>
                                <dd><?php echo branch_esc(trim((string)$branch['telephone2']) !== "" ? $branch['telephone2'] : "Not provided"); ?></dd>
                            </div>
                        </dl>

                        <a class="branch-open-btn" href="select-branch.php?select_branch_id=<?php echo urlencode((string)$branch['branchid']); ?>" onclick="return confirm('Do you want to open this branch?');">
                            <span><i class="fa fa-building-o" aria-hidden="true"></i> Open branch</span>
                            <i class="fa fa-arrow-right" aria-hidden="true"></i>
                        </a>

                        <details class="branch-card__branding">
                            <summary>Manage branch logo <i class="fa fa-chevron-down" aria-hidden="true"></i></summary>
                            <form method="post" action="select-branch.php" enctype="multipart/form-data" class="branch-logo-form">
                                <input type="hidden" name="branchid" value="<?php echo branch_esc($branch['branchid']); ?>">
                                <input type="hidden" name="initials" value="<?php echo branch_esc($branch['initials']); ?>">
                                <label for="branch-logo-file-<?php echo (int)$index; ?>-<?php echo branch_esc($branch['branchid']); ?>">Choose a new logo</label>
                                <div class="branch-upload-row">
                                    <input class="branch-file-input" id="branch-logo-file-<?php echo (int)$index; ?>-<?php echo branch_esc($branch['branchid']); ?>" type="file" name="logo" accept="image/*" required>
                                    <button class="branch-secondary-btn" type="submit" name="button_update_logo">
                                        <i class="fa fa-upload" aria-hidden="true"></i> Upload logo
                                    </button>
                                </div>
                            </form>
                        </details>
                    </article>
                    <?php } ?>
                </div>
                <?php } else { ?>
                <div class="branch-empty">No branches are available for this company yet.</div>
                <?php } ?>
            </section>
            <?php } ?>
        <?php } else { ?>
        <section class="branch-empty branch-empty--large">
            <i class="fa fa-building-o" aria-hidden="true"></i>
            <h3>No branches available</h3>
            <p>There are no company branches to display right now.</p>
        </section>
        <?php } ?>
    <?php } else { ?>
    <section class="branch-empty branch-empty--large">
        <i class="fa fa-lock" aria-hidden="true"></i>
        <h3>Access restricted</h3>
        <p>This page is available only for admin branch selection.</p>
    </section>
    <?php } ?>
    </section>
</main>
<footer class="branch-footer">
    <p><i class="fa fa-info-circle" aria-hidden="true"></i> Branch access is based on your account permissions.</p>
</footer>
</body>
</html>
