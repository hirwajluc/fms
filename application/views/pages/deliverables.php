<!DOCTYPE html>
<html lang="en" class="light-style layout-menu-fixed" dir="ltr"
      data-theme="theme-default" data-assets-path="<?=base_url();?>assets/"
      data-template="horizontal-menu-template-no-customizer">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />
  <meta name="robots" content="noindex, nofollow" />
  <title><?=htmlspecialchars($title);?></title>
  <link rel="icon" type="image/x-icon" href="<?=base_url();?>assets/img/favicon/favicon.ico" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="<?=base_url();?>assets/vendor/fonts/fontawesome.css" />
  <link rel="stylesheet" href="<?=base_url();?>assets/vendor/fonts/tabler-icons.css" />
  <link rel="stylesheet" href="<?=base_url();?>assets/vendor/fonts/flag-icons.css" />
  <link rel="stylesheet" href="<?=base_url();?>assets/vendor/css/rtl/core.css" />
  <link rel="stylesheet" href="<?=base_url();?>assets/vendor/css/rtl/theme-default.css" />
  <link rel="stylesheet" href="<?=base_url();?>assets/css/demo.css" />
  <link rel="stylesheet" href="<?=base_url();?>assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.css" />
  <link rel="stylesheet" href="<?=base_url();?>assets/vendor/libs/node-waves/node-waves.css" />
  <script src="<?=base_url();?>assets/vendor/js/helpers.js"></script>
  <script src="<?=base_url();?>assets/js/config.js"></script>
</head>
<?php
  $esc = function($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
  $size = function($bytes){
    $units = array('B', 'KB', 'MB', 'GB'); $i = 0; $bytes = (float)$bytes;
    while($bytes >= 1024 && $i < 3){ $bytes /= 1024; $i++; }
    return round($bytes, $i ? 1 : 0) . ' ' . $units[$i];
  };
  $is_viewer = $this->auth_manager->is_deliverable_viewer();
?>
<body>
<div class="layout-wrapper layout-navbar-full layout-horizontal layout-without-menu">
  <div class="layout-container">
    <?php include("navbar.php"); ?>
    <div class="layout-page">
      <div class="content-wrapper">
        <?php include("menu.php"); ?>

        <div class="container-xxl flex-grow-1 container-p-y">

          <h4 class="fw-bold py-3 mb-2">Project Deliverables</h4>
          <p class="text-muted mb-4">
            <?php if($is_sa): ?>
              Private deliverable pages. Nobody but Super Admins can open a deliverable until you give a person access on its page.
            <?php else: ?>
              The GREATER deliverables shared with you. You can view and download them; you cannot change them.
            <?php endif; ?>
          </p>

          <?php /* Flash messages are built by the Deliverables controller with every value already escaped */ ?>
          <?php if($this->session->flashdata('success')): ?>
          <div class="alert alert-success alert-dismissible" role="alert">
            <?=$this->session->flashdata('success');?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
          <?php endif; ?>
          <?php if($this->session->flashdata('error')): ?>
          <div class="alert alert-danger alert-dismissible" role="alert">
            <?=$this->session->flashdata('error');?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
          </div>
          <?php endif; ?>

          <?php if(!$ready): ?>
            <div class="alert alert-warning" role="alert">
              <i class="ti ti-alert-triangle me-1"></i>
              <?php if($is_sa): ?>
                Project Deliverables is not set up on this server yet: apply Part 4 of <code>db/database_update.sql</code>.
              <?php else: ?>
                No deliverables have been shared with you.
              <?php endif; ?>
            </div>
          <?php elseif(!$deliverables): ?>
            <div class="card border-0 shadow-sm">
              <div class="card-body text-center text-muted py-5">
                <i class="ti ti-file-certificate d-block mb-2" style="font-size:2.5rem"></i>
                <?=$is_sa ? 'No deliverable pages yet. Create one below.' : 'No deliverables have been shared with you.';?>
              </div>
            </div>
          <?php else: ?>
            <div class="row g-4">
              <?php foreach($deliverables as $d): ?>
              <div class="col-md-6 col-xl-4">
                <div class="card h-100 border-0 shadow-sm">
                  <div class="card-body d-flex flex-column">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                      <span class="badge bg-label-primary fs-6"><?=$esc($d['code']);?></span>
                      <span class="badge bg-label-secondary"><i class="ti ti-lock me-1"></i>Private</span>
                    </div>
                    <h5 class="mb-2"><?=$esc($d['title']);?></h5>
                    <?php if(!empty($d['description'])): ?>
                    <p class="text-muted small mb-3"><?=nl2br($esc($d['description']));?></p>
                    <?php endif; ?>
                    <div class="small text-muted mt-auto mb-3">
                      <i class="ti ti-files me-1"></i><?=(int)$d['file_count'];?> file<?=((int)$d['file_count'] === 1) ? '' : 's';?>
                      <?php if((int)$d['file_count'] > 0): ?>
                        · <?=$size($d['total_size']);?>
                        · updated <?=$esc(date('j M Y', strtotime($d['last_upload'])));?>
                      <?php endif; ?>
                    </div>
                    <a href="<?=base_url('deliverables/' . rawurlencode($d['code']));?>" class="btn btn-primary">
                      <i class="ti ti-folder-open me-1"></i> Open <?=$esc($d['code']);?>
                    </a>
                  </div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if($is_sa && $ready): ?>
          <div class="card border-0 shadow-sm mt-4" style="max-width:720px">
            <div class="card-header">
              <h5 class="mb-0"><i class="ti ti-plus me-1"></i> New deliverable page</h5>
            </div>
            <div class="card-body">
              <form method="post" action="<?=base_url('deliverables/save');?>">
                <input type="hidden" name="token" value="<?=$esc($token);?>" />
                <div class="row g-3">
                  <div class="col-sm-3">
                    <label class="form-label" for="newCode">Number</label>
                    <input type="text" class="form-control" id="newCode" name="code" placeholder="D5.1" required
                           pattern="[Dd][0-9]+(\.[0-9]+){0,2}" maxlength="20" />
                  </div>
                  <div class="col-sm-9">
                    <label class="form-label" for="newTitle">Title</label>
                    <input type="text" class="form-control" id="newTitle" name="title" required maxlength="255" />
                  </div>
                  <div class="col-12">
                    <label class="form-label" for="newDescription">Description <span class="text-muted">(optional)</span></label>
                    <textarea class="form-control" id="newDescription" name="description" rows="2" maxlength="2000"></textarea>
                  </div>
                </div>
                <button type="submit" class="btn btn-primary mt-3"><i class="ti ti-device-floppy me-1"></i> Create</button>
              </form>
            </div>
          </div>
          <?php endif; ?>

        </div><!-- /container -->

        <footer class="content-footer footer bg-footer-theme">
          <div class="container-xxl">
            <div class="footer-container d-flex align-items-center justify-content-between py-2 flex-md-row flex-column">
              <div>
                © <script>document.write(new Date().getFullYear());</script>,
                made with ❤️ by <a href="#" target="_blank" class="fw-semibold">ERASMUS+ GREATER</a>
              </div>
            </div>
          </div>
        </footer>

        <div class="content-backdrop fade"></div>
      </div>
    </div>
  </div>
</div>
<div class="layout-overlay layout-menu-toggle"></div>
<div class="drag-target"></div>

<script src="<?=base_url();?>assets/vendor/libs/jquery/jquery.js"></script>
<script src="<?=base_url();?>assets/vendor/libs/popper/popper.js"></script>
<script src="<?=base_url();?>assets/vendor/js/bootstrap.js"></script>
<script src="<?=base_url();?>assets/vendor/libs/perfect-scrollbar/perfect-scrollbar.js"></script>
<script src="<?=base_url();?>assets/vendor/libs/node-waves/node-waves.js"></script>
<script src="<?=base_url();?>assets/vendor/js/menu.js"></script>
<script src="<?=base_url();?>assets/js/main.js?v=<?=filemtime(FCPATH.'assets/js/main.js');?>"></script>
</body>
</html>
