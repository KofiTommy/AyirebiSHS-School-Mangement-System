<?php
session_start();
?>
<html>
<head>
<?php
include("links.php");
@$_SESSION['Message']="";

$userId = isset($_SESSION['USERID']) ? $_SESSION['USERID'] : '';
$userName = isset($_SESSION['FULLNAME']) ? $_SESSION['FULLNAME'] : '';
$photoFilename = '';
$uploadedAt = '';
$hasPhoto = false;

include("dbstring.php");
$sql = "SELECT filename, uploadeddatetime FROM tblsystemuser WHERE userid='$userId'";
$result = mysqli_query($con, $sql);
if($result && ($row = mysqli_fetch_array($result, MYSQLI_ASSOC))){
	$photoFilename = isset($row['filename']) ? $row['filename'] : '';
	$uploadedAt = isset($row['uploadeddatetime']) ? $row['uploadeddatetime'] : '';
	$hasPhoto = $photoFilename !== '';
}
?>
<style>
	#upload-profile-page {
		box-sizing: border-box;
		max-width: 1080px;
		margin: 36px auto 64px;
		padding: 0 24px;
		color: #172b4d;
		font-family: Arial, Helvetica, sans-serif;
	}

	#upload-profile-page *,
	#upload-profile-page *::before,
	#upload-profile-page *::after {
		box-sizing: border-box;
	}

	.profile-upload-heading {
		margin-bottom: 24px;
	}

	.profile-upload-eyebrow {
		margin: 0 0 8px;
		color: #3974c6;
		font-size: 12px;
		font-weight: 700;
		letter-spacing: 1.2px;
		text-transform: uppercase;
	}

	.profile-upload-heading h1 {
		margin: 0;
		color: #172b4d;
		font-size: clamp(26px, 4vw, 34px);
		font-weight: 700;
		letter-spacing: -0.7px;
	}

	.profile-upload-heading p {
		margin: 8px 0 0;
		color: #65758b;
		font-size: 15px;
		line-height: 1.6;
	}

	.profile-upload-card {
		display: grid;
		grid-template-columns: minmax(240px, 0.85fr) minmax(0, 1.5fr);
		overflow: hidden;
		border: 1px solid #e1e8f0;
		border-radius: 16px;
		background: #fff;
		box-shadow: 0 12px 36px rgba(24, 50, 84, 0.08);
	}

	.profile-upload-preview {
		display: flex;
		flex-direction: column;
		align-items: center;
		justify-content: center;
		min-height: 360px;
		padding: 36px 28px;
		background: linear-gradient(145deg, #f1f7ff, #e8f1fc);
		text-align: center;
	}

	.profile-upload-avatar {
		display: flex;
		width: 172px;
		height: 172px;
		align-items: center;
		justify-content: center;
		overflow: hidden;
		border: 5px solid #fff;
		border-radius: 50%;
		background: #dce9f8;
		box-shadow: 0 8px 24px rgba(38, 82, 137, 0.18);
		color: #6b8eb8;
	}

	.profile-upload-avatar img {
		display: block;
		width: 100%;
		height: 100%;
		object-fit: cover;
	}

	.profile-upload-avatar .fa {
		font-size: 64px;
	}

	.profile-upload-name {
		margin: 18px 0 5px;
		color: #172b4d;
		font-size: 18px;
		font-weight: 700;
		overflow-wrap: anywhere;
	}

	.profile-upload-status {
		display: inline-flex;
		align-items: center;
		gap: 7px;
		margin-top: 6px;
		padding: 7px 11px;
		border-radius: 20px;
		background: #fff;
		color: #63758d;
		font-size: 12px;
		font-weight: 600;
	}

	.profile-upload-status.is-uploaded {
		background: #e7f6ed;
		color: #28774a;
	}

	.profile-upload-date {
		margin: 12px 0 0;
		color: #708198;
		font-size: 12px;
	}

	.profile-upload-form {
		padding: 38px clamp(24px, 5vw, 56px);
	}

	.profile-upload-form h2 {
		margin: 0 0 8px;
		color: #172b4d;
		font-size: 20px;
	}

	.profile-upload-intro {
		margin: 0 0 24px;
		color: #65758b;
		font-size: 14px;
		line-height: 1.6;
	}

	.profile-upload-requirement {
		display: flex;
		gap: 12px;
		margin-bottom: 24px;
		padding: 14px 16px;
		border: 1px solid #dce9f7;
		border-radius: 10px;
		background: #f5f9fe;
		color: #526984;
		font-size: 13px;
		line-height: 1.5;
	}

	.profile-upload-requirement .fa {
		margin-top: 2px;
		color: #3974c6;
		font-size: 17px;
	}

	.profile-upload-file-label {
		display: block;
		margin-bottom: 8px;
		color: #283d59;
		font-size: 13px;
		font-weight: 700;
	}

	.profile-upload-input {
		display: block;
		width: 100%;
		min-height: 52px;
		padding: 8px;
		border: 1px solid #cbd6e3;
		border-radius: 9px;
		background: #fff;
		color: #526984;
		font-size: 13px;
	}

	.profile-upload-input::file-selector-button {
		margin-right: 12px;
		padding: 9px 13px;
		border: 0;
		border-radius: 6px;
		background: #edf3fa;
		color: #284f7f;
		font: inherit;
		font-weight: 700;
		cursor: pointer;
	}

	.profile-upload-input:focus-visible,
	.profile-upload-submit:focus-visible {
		outline: 3px solid rgba(57, 116, 198, 0.3);
		outline-offset: 2px;
	}

	.profile-upload-selected {
		min-height: 18px;
		margin: 8px 0 20px;
		color: #708198;
		font-size: 12px;
		overflow-wrap: anywhere;
	}

	.profile-upload-submit {
		display: inline-flex;
		min-height: 46px;
		align-items: center;
		justify-content: center;
		gap: 9px;
		padding: 0 20px;
		border: 0;
		border-radius: 8px;
		background: #2867b2;
		box-shadow: 0 4px 10px rgba(40, 103, 178, 0.2);
		color: #fff;
		font-size: 14px;
		font-weight: 700;
		cursor: pointer;
		transition: background-color 0.18s ease, transform 0.18s ease;
	}

	.profile-upload-submit:hover {
		transform: translateY(-1px);
		background: #1d548f;
	}

	@media (max-width: 680px) {
		#upload-profile-page {
			margin-top: 24px;
			padding: 0 16px;
		}

		.profile-upload-card {
			grid-template-columns: 1fr;
		}

		.profile-upload-preview {
			min-height: 280px;
			padding: 28px 20px;
		}

		.profile-upload-avatar {
			width: 144px;
			height: 144px;
		}

		.profile-upload-form {
			padding: 28px 22px 32px;
		}

		.profile-upload-submit {
			width: 100%;
		}
	}
</style>
</head>

<body>
	<div class="header">
		<?php include("menu.php"); ?>
	</div>

	<main id="upload-profile-page">
		<header class="profile-upload-heading">
			<p class="profile-upload-eyebrow">Account settings</p>
			<h1>Profile photo</h1>
			<p>Keep your school account recognizable with a clear passport-size photo.</p>
		</header>

		<section class="profile-upload-card" aria-label="Profile photo settings">
			<div class="profile-upload-preview">
				<div class="profile-upload-avatar">
					<?php if($hasPhoto){ ?>
						<img id="profile-photo-preview" src="uploads/<?php echo htmlspecialchars($photoFilename, ENT_QUOTES, "UTF-8"); ?>" alt="Current profile photo">
					<?php } else { ?>
						<img id="profile-photo-preview" src="" alt="Profile photo preview" hidden>
						<span id="profile-photo-placeholder" aria-hidden="true"><i class="fa fa-user"></i></span>
					<?php } ?>
				</div>
				<p class="profile-upload-name"><?php echo htmlspecialchars($userName, ENT_QUOTES, "UTF-8"); ?></p>
				<span class="profile-upload-status<?php echo $hasPhoto ? ' is-uploaded' : ''; ?>">
					<i class="fa <?php echo $hasPhoto ? 'fa-check-circle' : 'fa-camera'; ?>" aria-hidden="true"></i>
					<?php echo $hasPhoto ? 'Photo uploaded' : 'No photo uploaded'; ?>
				</span>
				<?php if($hasPhoto && $uploadedAt !== ''){ ?>
					<p class="profile-upload-date">Last updated <?php echo htmlspecialchars($uploadedAt, ENT_QUOTES, "UTF-8"); ?></p>
				<?php } ?>
			</div>

			<div class="profile-upload-form">
				<h2>Update your photo</h2>
				<p class="profile-upload-intro">Choose a clear, recent image where your face is easy to recognize. Your photo will appear across your school account.</p>

				<div class="profile-upload-requirement">
					<i class="fa fa-info-circle" aria-hidden="true"></i>
					<span>Use a passport-size photo with your face centered and a simple background for the best result.</span>
				</div>

				<form method="post" action="upload-image.php" enctype="multipart/form-data">
					<input type="hidden" id="userid" name="userid" value="<?php echo htmlspecialchars((string)$userId, ENT_QUOTES, "UTF-8"); ?>">
					<label class="profile-upload-file-label" for="file1">Choose a photo</label>
					<input class="profile-upload-input" type="file" id="file1" name="file1" accept="image/*" required>
					<p class="profile-upload-selected" id="selected-photo-name" aria-live="polite">No file selected</p>
					<button class="profile-upload-submit" id="submit_photo" name="submit_photo" type="submit">
						<i class="fa fa-upload" aria-hidden="true"></i>
						Upload photo
					</button>
				</form>
			</div>
		</section>
	</main>

	<script>
		(function () {
			var fileInput = document.getElementById('file1');
			var fileName = document.getElementById('selected-photo-name');
			var preview = document.getElementById('profile-photo-preview');
			var placeholder = document.getElementById('profile-photo-placeholder');

			fileInput.addEventListener('change', function () {
				var file = fileInput.files && fileInput.files[0];
				fileName.textContent = file ? file.name : 'No file selected';

				if (!file || !file.type || file.type.indexOf('image/') !== 0) {
					return;
				}

				preview.src = URL.createObjectURL(file);
				preview.hidden = false;
				if (placeholder) {
					placeholder.hidden = true;
				}
			});
		}());
	</script>
</body>
</html>
