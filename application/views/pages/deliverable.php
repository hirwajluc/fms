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
  <link rel="stylesheet" href="<?=asset_url('vendor/fonts/fontawesome.css');?>" />
  <link rel="stylesheet" href="<?=asset_url('vendor/fonts/tabler-icons.css');?>" />
  <link rel="stylesheet" href="<?=asset_url('vendor/fonts/flag-icons.css');?>" />
  <link rel="stylesheet" href="<?=asset_url('vendor/css/rtl/core.css');?>" />
  <link rel="stylesheet" href="<?=asset_url('vendor/css/rtl/theme-default.css');?>" />
  <link rel="stylesheet" href="<?=asset_url('css/demo.css');?>" />
  <link rel="stylesheet" href="<?=asset_url('vendor/libs/perfect-scrollbar/perfect-scrollbar.css');?>" />
  <link rel="stylesheet" href="<?=asset_url('vendor/libs/node-waves/node-waves.css');?>" />
  <script src="<?=asset_url('vendor/js/helpers.js');?>"></script>
  <script src="<?=asset_url('js/config.js');?>"></script>
  <style>
    .dlv-tree details > summary { list-style: none; cursor: pointer; }
    .dlv-tree details > summary::-webkit-details-marker { display: none; }
    .dlv-tree details > summary .dlv-caret { transition: transform .15s; display: inline-block; }
    .dlv-tree details[open] > summary .dlv-caret { transform: rotate(90deg); }
    .dlv-tree .dlv-children { margin-left: 1.15rem; border-left: 1px dashed #dbdade; padding-left: .6rem; }
    .dlv-row { padding: .3rem .5rem; border-radius: .375rem; }
    .dlv-row:hover { background: #f4f5fa; }
    .dlv-row .dlv-name { word-break: break-word; }
    .dlv-row .dlv-actions .btn { padding: .2rem .45rem; }
  </style>
</head>
<?php
  $esc = function($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
  $size = function($bytes){
    $units = array('B', 'KB', 'MB', 'GB'); $i = 0; $bytes = (float)$bytes;
    while($bytes >= 1024 && $i < 3){ $bytes /= 1024; $i++; }
    return round($bytes, $i ? 1 : 0) . ' ' . $units[$i];
  };
  // What file-preview.js can show: its own types, plus code and text files shown as text
  $preview_ext = function($name){
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if(in_array($ext, array('pdf', 'png', 'jpg', 'jpeg', 'docx', 'xlsx', 'xls', 'pptx', 'txt'), TRUE)){ return $ext; }
    $text = array('md', 'csv', 'json', 'yml', 'yaml', 'xml', 'ini', 'cfg', 'conf', 'properties', 'log',
                  'c', 'h', 'cpp', 'hpp', 'cc', 'ino', 'py', 'js', 'ts', 'css', 'java', 'kt', 'go', 'rs', 'sh', 'mk', 'cmake', 'lock', 'toml');
    return in_array($ext, $text, TRUE) ? 'txt' : NULL;
  };
  $icon = function($name){
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $map = array('pdf' => 'ti-file-description text-danger', 'docx' => 'ti-file-text text-primary', 'doc' => 'ti-file-text text-primary',
                 'pptx' => 'ti-presentation text-warning', 'ppt' => 'ti-presentation text-warning',
                 'xlsx' => 'ti-file-spreadsheet text-success', 'xls' => 'ti-file-spreadsheet text-success', 'csv' => 'ti-file-spreadsheet text-success',
                 'png' => 'ti-photo text-info', 'jpg' => 'ti-photo text-info', 'jpeg' => 'ti-photo text-info',
                 'zip' => 'ti-file-zip', 'txt' => 'ti-file-text', 'md' => 'ti-markdown');
    if(isset($map[$ext])){ return $map[$ext]; }
    return in_array($ext, array('c', 'h', 'cpp', 'hpp', 'ino', 'py', 'js', 'json', 'yml', 'yaml', 'properties', 'mk', 'lock'), TRUE) ? 'ti-file-code' : 'ti-file';
  };
  $code = $deliverable['code'];
  $total_files = (int)$tree['count'];
  $shared_with = $is_sa ? count($grants) : 0;

  // One folder level of the tree: its files, then its sub-folders (top level open)
  $render = function($node, $depth) use (&$render, $esc, $size, $preview_ext, $icon, $is_sa){
    foreach($node['files'] as $f){
      $url = base_url('deliverables/file/' . (int)$f['file_id']);
      $pext = $preview_ext($f['name']);
      echo '<div class="dlv-row d-flex align-items-center gap-2">';
      echo '<i class="ti ' . $icon($f['name']) . ' flex-shrink-0"></i>';
      if($pext){
        echo '<a href="#" class="dlv-name flex-grow-1" data-preview-url="' . $esc($url) . '" data-preview-name="' . $esc($f['name']) . '" data-preview-ext="' . $esc($pext) . '">' . $esc($f['name']) . '</a>';
      } else {
        echo '<a href="' . $esc($url) . '" class="dlv-name flex-grow-1">' . $esc($f['name']) . '</a>';
      }
      echo '<span class="text-muted small text-nowrap" title="SHA-256 ' . $esc($f['sha256']) . '">' . $size($f['size']) . '</span>';
      echo '<span class="dlv-actions text-nowrap">';
      if($pext){
        echo '<button type="button" class="btn btn-sm btn-icon btn-text-secondary" title="Preview" aria-label="Preview ' . $esc($f['name']) . '" data-preview-url="' . $esc($url) . '" data-preview-name="' . $esc($f['name']) . '" data-preview-ext="' . $esc($pext) . '"><i class="ti ti-eye"></i></button>';
      }
      echo '<a class="btn btn-sm btn-icon btn-text-secondary" href="' . $esc($url) . '" title="Download" aria-label="Download ' . $esc($f['name']) . '"><i class="ti ti-download"></i></a>';
      if($is_sa){
        echo '<button type="button" class="btn btn-sm btn-icon btn-text-danger js-delete-file" title="Delete" aria-label="Delete ' . $esc($f['name']) . '" data-file-id="' . (int)$f['file_id'] . '" data-name="' . $esc($f['rel_path']) . '"><i class="ti ti-trash"></i></button>';
      }
      echo '</span></div>';
    }
    foreach($node['folders'] as $name => $folder){
      echo '<details' . ($depth === 0 ? ' open' : '') . '>';
      echo '<summary class="dlv-row d-flex align-items-center gap-2">';
      echo '<i class="ti ti-chevron-right dlv-caret text-muted flex-shrink-0"></i><i class="ti ti-folder text-warning flex-shrink-0"></i>';
      echo '<span class="dlv-name flex-grow-1 fw-semibold">' . $esc($name) . '</span>';
      echo '<span class="text-muted small text-nowrap">' . (int)$folder['count'] . ' file' . ($folder['count'] == 1 ? '' : 's') . ' · ' . $size($folder['size']) . '</span>';
      if($is_sa){
        echo '<span class="dlv-actions text-nowrap"><button type="button" class="btn btn-sm btn-icon btn-text-danger js-delete-folder" title="Delete folder" aria-label="Delete folder ' . $esc($name) . '" data-folder="' . $esc($folder['path']) . '" data-count="' . (int)$folder['count'] . '"><i class="ti ti-trash"></i></button></span>';
      }
      echo '</summary><div class="dlv-children">';
      $render($folder, $depth + 1);
      echo '</div></details>';
    }
  };
?>
<body>
<div class="layout-wrapper layout-navbar-full layout-horizontal layout-without-menu">
  <div class="layout-container">
    <?php include("navbar.php"); ?>
    <div class="layout-page">
      <div class="content-wrapper">
        <?php include("menu.php"); ?>

        <div class="container-xxl flex-grow-1 container-p-y">

          <h4 class="fw-bold py-3 mb-3">
            <a href="<?=base_url('deliverables');?>" class="text-muted fw-light">Project Deliverables /</a> <?=$esc($code);?>
          </h4>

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

          <!-- Header -->
          <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
              <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                <div class="flex-grow-1" style="min-width:260px">
                  <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="badge bg-label-primary fs-6"><?=$esc($code);?></span>
                    <?php if($is_sa): ?>
                      <span class="badge bg-label-secondary"><i class="ti ti-lock me-1"></i>Private · shared with <?=$shared_with;?> <?=$shared_with === 1 ? 'person' : 'people';?></span>
                    <?php else: ?>
                      <span class="badge bg-label-info"><i class="ti ti-eye me-1"></i>Shared with you · view and download only</span>
                    <?php endif; ?>
                  </div>
                  <h4 class="mb-2"><?=$esc($deliverable['title']);?></h4>
                  <?php if(!empty($deliverable['description'])): ?>
                    <p class="text-muted mb-2"><?=nl2br($esc($deliverable['description']));?></p>
                  <?php endif; ?>
                  <div class="small text-muted">
                    <i class="ti ti-files me-1"></i><?=$total_files;?> file<?=$total_files === 1 ? '' : 's';?>
                    <?php if($total_files): ?> · <?=$size($tree['size']);?><?php endif; ?>
                  </div>
                </div>
                <?php if($total_files): ?>
                <div>
                  <a class="btn btn-primary" href="<?=base_url('deliverables/zip/' . rawurlencode($code));?>">
                    <i class="ti ti-file-zip me-1"></i> Download all (ZIP)
                  </a>
                </div>
                <?php endif; ?>
              </div>
              <?php if($is_sa): ?>
              <hr class="my-3" />
              <div class="small">
                <span class="text-muted">Link for the deliverable report (works only for people who are given access):</span>
                <div class="input-group input-group-sm mt-1" style="max-width:560px">
                  <input type="text" class="form-control" id="pageUrl" value="<?=$esc($page_url);?>" readonly />
                  <button class="btn btn-outline-secondary" type="button" id="copyUrl"><i class="ti ti-copy me-1"></i>Copy</button>
                </div>
              </div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Files -->
          <div class="card border-0 shadow-sm mb-4">
            <div class="card-header d-flex align-items-center justify-content-between">
              <h5 class="mb-0"><i class="ti ti-folders me-1"></i> Report and materials</h5>
              <?php if($total_files): ?>
              <div class="btn-group btn-group-sm">
                <button type="button" class="btn btn-outline-secondary" id="expandAll">Expand all</button>
                <button type="button" class="btn btn-outline-secondary" id="collapseAll">Collapse all</button>
              </div>
              <?php endif; ?>
            </div>
            <div class="card-body dlv-tree">
              <?php if(!$total_files): ?>
                <p class="text-muted mb-0"><?=$is_sa ? 'No files yet. Upload the report and the materials below.' : 'No files have been added yet.';?></p>
              <?php else: ?>
                <?php $render($tree, 0); ?>
                <p class="text-muted small mt-3 mb-0"><i class="ti ti-info-circle me-1"></i>Click a file name to preview it. Code and text files open as plain text; other types can be downloaded.</p>
              <?php endif; ?>
            </div>
          </div>

          <?php if($is_sa): ?>
          <div class="row g-4">
            <!-- Upload -->
            <div class="col-xl-6">
              <div class="card border-0 shadow-sm h-100" id="uploadPanel"
                   data-url="<?=$esc(base_url('deliverables/upload'));?>"
                   data-id="<?=(int)$deliverable['deliverable_id'];?>"
                   data-token="<?=$esc($token);?>"
                   data-max="<?=(int)$max_upload;?>">
                <div class="card-header">
                  <h5 class="mb-0"><i class="ti ti-upload me-1"></i> Add files</h5>
                </div>
                <div class="card-body">
                  <p class="small text-muted">Upload single files or a whole folder (its sub-folders are kept). Files are stored privately and only open for the people listed under Access.
                    Largest file the server accepts: <strong><?=$max_upload ? $size($max_upload) : 'unknown';?></strong>.</p>
                  <div class="d-flex flex-wrap gap-2 mb-3">
                    <label class="btn btn-outline-primary mb-0"><i class="ti ti-file-plus me-1"></i> Choose files
                      <input type="file" id="pickFiles" multiple hidden />
                    </label>
                    <label class="btn btn-outline-primary mb-0"><i class="ti ti-folder-plus me-1"></i> Choose a folder
                      <input type="file" id="pickFolder" webkitdirectory directory multiple hidden />
                    </label>
                  </div>
                  <div class="mb-3">
                    <label class="form-label" for="targetFolder">Put them in folder <span class="text-muted">(empty = top level, where the report goes)</span></label>
                    <input type="text" class="form-control" id="targetFolder" list="folderList" placeholder="e.g. Materials" maxlength="400" />
                    <datalist id="folderList">
                      <?php foreach($folders as $folder): ?><option value="<?=$esc($folder);?>"></option><?php endforeach; ?>
                    </datalist>
                  </div>
                  <div class="form-check mb-1" id="keepRootWrap" hidden>
                    <input class="form-check-input" type="checkbox" id="keepRoot" />
                    <label class="form-check-label" for="keepRoot">Keep the chosen folder's own name (<span id="rootName"></span>/…)</label>
                  </div>
                  <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="replaceExisting" />
                    <label class="form-check-label" for="replaceExisting">Replace files that are already here (otherwise they are skipped)</label>
                  </div>
                  <div id="uploadSummary" class="small mb-2"></div>
                  <ul id="uploadPreview" class="small text-muted mb-3 ps-3"></ul>
                  <button type="button" class="btn btn-primary" id="startUpload" disabled><i class="ti ti-upload me-1"></i> Upload</button>
                  <div class="progress mt-3" style="height:8px" hidden id="uploadProgressWrap">
                    <div class="progress-bar" role="progressbar" id="uploadProgress" style="width:0%"></div>
                  </div>
                  <div id="uploadResult" class="small mt-2" role="status" aria-live="polite"></div>
                </div>
              </div>
            </div>

            <!-- Details -->
            <div class="col-xl-6">
              <div class="card border-0 shadow-sm h-100">
                <div class="card-header">
                  <h5 class="mb-0"><i class="ti ti-pencil me-1"></i> Details</h5>
                </div>
                <div class="card-body">
                  <form method="post" action="<?=base_url('deliverables/save');?>">
                    <input type="hidden" name="token" value="<?=$esc($token);?>" />
                    <input type="hidden" name="deliverable_id" value="<?=(int)$deliverable['deliverable_id'];?>" />
                    <div class="mb-3">
                      <label class="form-label" for="editTitle">Title</label>
                      <input type="text" class="form-control" id="editTitle" name="title" value="<?=$esc($deliverable['title']);?>" required maxlength="255" />
                    </div>
                    <div class="mb-3">
                      <label class="form-label" for="editDescription">Description</label>
                      <textarea class="form-control" id="editDescription" name="description" rows="4" maxlength="2000"><?=$esc($deliverable['description']);?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i> Save</button>
                  </form>
                </div>
              </div>
            </div>

            <!-- Access -->
            <div class="col-12">
              <div class="card border-0 shadow-sm">
                <div class="card-header">
                  <h5 class="mb-1"><i class="ti ti-shield-lock me-1"></i> Access</h5>
                  <p class="small text-muted mb-0">Super Admins always have access. Everyone else needs to be listed here, and can only view and download this deliverable.
                    Removing someone, or suspending a reviewer account, takes effect on their next click.</p>
                </div>
                <div class="table-responsive">
                  <table class="table table-sm mb-0 align-middle">
                    <thead><tr><th>Person</th><th>Account</th><th>Status</th><th>Access given</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                    <?php if(!$grants): ?>
                      <tr><td colspan="5" class="text-muted">Nobody else has access. This deliverable is visible to Super Admins only.</td></tr>
                    <?php endif; ?>
                    <?php foreach($grants as $g):
                      $gname = trim($g['first_name'] . ' ' . $g['last_name']);
                      $is_reviewer = $g['role_name'] === Auth_manager::ROLE_DELIVERABLE_VIEWER;
                      $org = $is_reviewer ? $g['department'] : $g['partner_name']; ?>
                      <tr>
                        <td>
                          <div class="fw-semibold"><?=$esc($gname);?></div>
                          <div class="small text-muted"><?=$esc($g['email']);?><?=$org ? ' · ' . $esc($org) : '';?></div>
                        </td>
                        <td>
                          <span class="badge <?=$is_reviewer ? 'bg-label-info' : 'bg-label-secondary';?>"><?=$esc($this->auth_manager->get_role_display_name($g['role_name']));?></span>
                          <?php if(!empty($g['password_locked'])): ?><div class="small text-muted mt-1" title="One account shared by the reviewers: only a Super Admin can change its password">Shared account</div><?php endif; ?>
                        </td>
                        <td>
                          <?php if($g['status'] === 'active'): ?>
                            <span class="badge bg-label-success">Active</span>
                          <?php else: ?>
                            <span class="badge bg-label-danger"><?=$esc(ucfirst($g['status']));?></span>
                          <?php endif; ?>
                          <div class="small text-muted"><?=$g['last_login'] ? 'last login ' . $esc(date('j M Y', strtotime($g['last_login']))) : 'never logged in';?></div>
                        </td>
                        <td class="small">
                          <?=$esc(date('j M Y', strtotime($g['granted_at'])));?>
                          <?php if($g['granted_by_first']): ?><div class="text-muted">by <?=$esc(trim($g['granted_by_first'] . ' ' . $g['granted_by_last']));?></div><?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                          <?php if($is_reviewer): ?>
                          <button type="button" class="btn btn-sm btn-outline-primary js-viewer-password" data-user="<?=(int)$g['user_id'];?>"
                                  data-name="<?=$esc($gname);?>" data-email="<?=$esc($g['email']);?>" data-shared="<?=!empty($g['password_locked']) ? '1' : '0';?>">
                            <i class="ti ti-key me-1"></i>Change password
                          </button>
                          <form method="post" action="<?=base_url('deliverables/accountStatus');?>" class="d-inline js-confirm"
                                data-confirm="<?=$g['status'] === 'active' ? $esc('Suspend ' . $gname . '\'s account? They will not be able to open anything until you reactivate it.') : $esc('Reactivate ' . $gname . '\'s account?');?>">
                            <input type="hidden" name="token" value="<?=$esc($token);?>" />
                            <input type="hidden" name="deliverable_id" value="<?=(int)$deliverable['deliverable_id'];?>" />
                            <input type="hidden" name="user_id" value="<?=(int)$g['user_id'];?>" />
                            <input type="hidden" name="status" value="<?=$g['status'] === 'active' ? 'suspended' : 'active';?>" />
                            <button type="submit" class="btn btn-sm btn-outline-warning"><?=$g['status'] === 'active' ? 'Suspend account' : 'Reactivate';?></button>
                          </form>
                          <?php endif; ?>
                          <form method="post" action="<?=base_url('deliverables/revoke');?>" class="d-inline js-confirm"
                                data-confirm="<?=$esc('Remove ' . $gname . '\'s access to ' . $code . '?');?>">
                            <input type="hidden" name="token" value="<?=$esc($token);?>" />
                            <input type="hidden" name="deliverable_id" value="<?=(int)$deliverable['deliverable_id'];?>" />
                            <input type="hidden" name="user_id" value="<?=(int)$g['user_id'];?>" />
                            <button type="submit" class="btn btn-sm btn-outline-danger">Remove access</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
                <div class="card-body border-top">
                  <div class="row g-4">
                    <div class="col-lg-5">
                      <h6 class="mb-1">Give access to an existing FMS user</h6>
                      <p class="small text-muted">They keep their usual FMS access and can also open <?=$esc($code);?> (view and download only).</p>
                      <form method="post" action="<?=base_url('deliverables/grant');?>">
                        <input type="hidden" name="token" value="<?=$esc($token);?>" />
                        <input type="hidden" name="deliverable_id" value="<?=(int)$deliverable['deliverable_id'];?>" />
                        <select class="form-select mb-2" name="user_id" required <?=$candidates ? '' : 'disabled';?> aria-label="FMS user">
                          <option value=""><?=$candidates ? 'Choose a person…' : 'Everyone already has access';?></option>
                          <?php foreach($candidates as $c): ?>
                            <option value="<?=(int)$c['user_id'];?>"><?=$esc(trim($c['first_name'] . ' ' . $c['last_name']) . ' — ' . $c['email'] . ' — ' . $this->auth_manager->get_role_display_name($c['role_name']) . ($c['partner_short_name'] ? ' (' . $c['partner_short_name'] . ')' : ''));?></option>
                          <?php endforeach; ?>
                        </select>
                        <div class="form-check mb-2">
                          <input class="form-check-input" type="checkbox" name="notify" value="1" id="grantNotify" checked />
                          <label class="form-check-label small" for="grantNotify">Email them the link</label>
                        </div>
                        <button type="submit" class="btn btn-primary" <?=$candidates ? '' : 'disabled';?>><i class="ti ti-user-check me-1"></i> Give access</button>
                      </form>
                    </div>
                    <div class="col-lg-7">
                      <h6 class="mb-1">Create a reviewer account</h6>
                      <p class="small text-muted">For someone outside the FMS (a reviewer or officer). The account can open <?=$esc($code);?> only: no other FMS page, upload, change or delete.
                        The link and a temporary password are emailed; the password must be changed at first login.</p>
                      <form method="post" action="<?=base_url('deliverables/createViewer');?>">
                        <input type="hidden" name="token" value="<?=$esc($token);?>" />
                        <input type="hidden" name="deliverable_id" value="<?=(int)$deliverable['deliverable_id'];?>" />
                        <div class="row g-2">
                          <div class="col-sm-6"><input type="text" class="form-control" name="first_name" placeholder="First name" required maxlength="100" aria-label="First name" /></div>
                          <div class="col-sm-6"><input type="text" class="form-control" name="last_name" placeholder="Last name" required maxlength="100" aria-label="Last name" /></div>
                          <div class="col-sm-6"><input type="email" class="form-control" name="email" placeholder="Email" required maxlength="255" aria-label="Email" /></div>
                          <div class="col-sm-6"><input type="text" class="form-control" name="organisation" placeholder="Organisation (optional)" maxlength="100" aria-label="Organisation" /></div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-2"><i class="ti ti-user-plus me-1"></i> Create account and give access</button>
                      </form>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- One hidden form for the delete buttons -->
          <form method="post" action="<?=base_url('deliverables/deleteFiles');?>" id="deleteForm" hidden>
            <input type="hidden" name="token" value="<?=$esc($token);?>" />
            <input type="hidden" name="deliverable_id" value="<?=(int)$deliverable['deliverable_id'];?>" />
            <input type="hidden" name="file_id" value="" />
            <input type="hidden" name="folder" value="" />
          </form>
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

<?php if($is_sa): ?>
<!-- New password for a reviewer account (Super Admin) -->
<div class="modal fade" id="viewerPasswordModal" tabindex="-1" aria-labelledby="viewerPasswordTitle" aria-hidden="true"
     data-url="<?=base_url('deliverables/viewerPassword');?>" data-token="<?=$esc($token);?>" data-deliverable="<?=(int)$deliverable['deliverable_id'];?>">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" id="viewerPasswordForm" autocomplete="off" novalidate>
      <div class="modal-header">
        <h5 class="modal-title" id="viewerPasswordTitle"><i class="ti ti-key me-1"></i> Change password</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="mb-3"><strong id="vpName"></strong><br><span class="small text-muted" id="vpEmail"></span></p>
        <label class="form-label" for="vpPassword">New password</label>
        <div class="input-group">
          <input type="text" class="form-control font-monospace" id="vpPassword" maxlength="64" spellcheck="false" autocomplete="new-password" autocapitalize="off" aria-describedby="vpHelp" />
          <button type="button" class="btn btn-outline-secondary" id="vpGenerate" title="Generate another strong password"><i class="ti ti-refresh"></i><span class="d-none d-sm-inline ms-1">Generate</span></button>
          <button type="button" class="btn btn-outline-secondary" id="vpCopy" title="Copy the password"><i class="ti ti-copy"></i><span class="d-none d-sm-inline ms-1" id="vpCopyText">Copy</span></button>
        </div>
        <div class="form-text" id="vpHelp">A strong password has been generated. Generate another, or type your own: 12 to 64 characters with upper- and lower-case letters, digits and a symbol (not &lt; &gt; % &amp; " ' \).</div>
        <div class="alert alert-warning small mt-3 mb-0" id="vpShared">All reviewers use this shared account: once saved, the old password stops working, so give the new one to every reviewer. No email is sent.</div>
        <div class="alert alert-info small mt-3 mb-0 d-none" id="vpPersonal">Give this password to the person yourself (no email is sent). They will choose their own at their next sign-in.</div>
        <div class="alert alert-danger small mt-3 mb-0 d-none" id="vpError" role="alert"></div>
        <div class="alert alert-success small mt-3 mb-0 d-none" id="vpDone" role="status"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal" id="vpClose">Cancel</button>
        <button type="submit" class="btn btn-primary" id="vpSave"><i class="ti ti-device-floppy me-1"></i>Save new password</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- File preview -->
<div class="modal fade" id="filePreviewModal" tabindex="-1" aria-hidden="true"
     data-viewer="<?=base_url('assets/js/file-preview/viewer.html');?>?v=<?=filemtime(FCPATH . 'assets/js/file-preview/viewer.html');?>">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title text-truncate" id="filePreviewTitle">Preview</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-0" id="filePreviewBody" style="height:75vh;background:#f4f5fa;"></div>
      <div class="modal-footer">
        <a href="#" id="filePreviewDownload" class="btn btn-primary"><i class="ti ti-download me-1"></i> Download</a>
        <button type="button" class="btn btn-label-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<script src="<?=asset_url('vendor/libs/jquery/jquery.js');?>"></script>
<script src="<?=asset_url('vendor/libs/popper/popper.js');?>"></script>
<script src="<?=asset_url('vendor/js/bootstrap.js');?>"></script>
<script src="<?=asset_url('vendor/libs/perfect-scrollbar/perfect-scrollbar.js');?>"></script>
<script src="<?=asset_url('vendor/libs/node-waves/node-waves.js');?>"></script>
<script src="<?=asset_url('vendor/js/menu.js');?>"></script>
<script src="<?=base_url();?>assets/js/main.js?v=<?=filemtime(FCPATH.'assets/js/main.js');?>"></script>
<script src="<?=base_url();?>assets/js/file-preview.js?v=<?=filemtime(FCPATH . 'assets/js/file-preview.js');?>"></script>
<script>
(function(){
  'use strict';
  var $ = function(id){ return document.getElementById(id); };

  // The file name links open the preview, not the top of the page
  document.addEventListener('click', function(e){
    if(e.target.closest('a[data-preview-url]')){ e.preventDefault(); }
  });

  // Expand / collapse the folders
  if($('expandAll')){
    $('expandAll').addEventListener('click', function(){ document.querySelectorAll('.dlv-tree details').forEach(function(d){ d.open = true; }); });
    $('collapseAll').addEventListener('click', function(){ document.querySelectorAll('.dlv-tree details').forEach(function(d){ d.open = false; }); });
  }

  if(!$('uploadPanel')){ return; }   // everything below is for Super Admins

  $('copyUrl').addEventListener('click', function(){
    var input = $('pageUrl');
    input.select();
    (navigator.clipboard ? navigator.clipboard.writeText(input.value) : Promise.reject()).catch(function(){ document.execCommand('copy'); });
    this.innerHTML = '<i class="ti ti-check me-1"></i>Copied';
  });

  // Confirm before access changes
  document.querySelectorAll('form.js-confirm').forEach(function(form){
    form.addEventListener('submit', function(e){ if(!confirm(form.dataset.confirm)){ e.preventDefault(); } });
  });

  // Delete a file or a whole folder
  var del = $('deleteForm');
  document.addEventListener('click', function(e){
    var file = e.target.closest('.js-delete-file'), folder = e.target.closest('.js-delete-folder');
    if(!file && !folder){ return; }
    e.preventDefault();
    e.stopPropagation();
    if(file){
      if(!confirm('Delete ' + file.dataset.name + '? This cannot be undone.')){ return; }
      del.elements.file_id.value = file.dataset.fileId;
      del.elements.folder.value = '';
    } else {
      if(!confirm('Delete the folder ' + folder.dataset.folder + ' and all ' + folder.dataset.count + ' file(s) in it? This cannot be undone.')){ return; }
      del.elements.file_id.value = '';
      del.elements.folder.value = folder.dataset.folder;
    }
    del.submit();
  }, true);

  // ---------------------------------------------------------------- upload
  var panel = $('uploadPanel'), maxBytes = Number(panel.dataset.max) || 0;
  var JUNK = /(^|\/)(\.DS_Store|Thumbs\.db|desktop\.ini)$|(^|\/)__MACOSX\//i;
  var picked = [], fromFolder = false, busy = false;

  function human(n){
    var u = ['B', 'KB', 'MB', 'GB'], i = 0;
    while(n >= 1024 && i < 3){ n /= 1024; i++; }
    return (i ? n.toFixed(1) : n) + ' ' + u[i];
  }
  function cleanFolder(s){
    return String(s || '').replace(/\\/g, '/').split('/').map(function(p){ return p.trim(); })
      .filter(function(p){ return p !== '' && p !== '.' && p !== '..'; }).join('/');
  }
  function targetPath(file){
    var rel = fromFolder ? (file.webkitRelativePath || file.name) : file.name;
    if(fromFolder && !$('keepRoot').checked){ rel = rel.split('/').slice(1).join('/'); }
    var folder = cleanFolder($('targetFolder').value);
    return (folder ? folder + '/' : '') + rel;
  }
  function li(text, cls){
    var el = document.createElement('li');
    el.textContent = text;
    if(cls){ el.className = cls; }
    return el;
  }
  function refresh(){
    var list = $('uploadPreview'), total = 0, tooBig = picked.filter(function(f){ return maxBytes && f.size > maxBytes; });
    list.innerHTML = '';
    picked.forEach(function(f){ total += f.size; });
    picked.slice(0, 6).forEach(function(f){ list.appendChild(li(targetPath(f))); });
    if(picked.length > 6){ list.appendChild(li('… and ' + (picked.length - 6) + ' more')); }
    tooBig.forEach(function(f){ list.appendChild(li('Too large for the server, will be skipped: ' + targetPath(f) + ' (' + human(f.size) + ')', 'text-danger')); });
    $('uploadSummary').textContent = picked.length ? picked.length + ' file(s), ' + human(total) + ' — they will be saved as:' : '';
    $('startUpload').disabled = busy || !picked.length;
  }
  function pick(input, folder){
    fromFolder = folder;
    picked = Array.prototype.filter.call(input.files, function(f){ return !JUNK.test(f.webkitRelativePath || f.name); });
    $('keepRootWrap').hidden = !folder || !picked.length;
    if(folder && picked.length){ $('rootName').textContent = (picked[0].webkitRelativePath || '').split('/')[0]; }
    $('uploadResult').innerHTML = '';
    input.value = '';
    refresh();
  }
  $('pickFiles').addEventListener('change', function(){ pick(this, false); });
  $('pickFolder').addEventListener('change', function(){ pick(this, true); });
  $('targetFolder').addEventListener('input', refresh);
  $('keepRoot').addEventListener('change', refresh);

  $('startUpload').addEventListener('click', function(){
    if(busy || !picked.length){ return; }
    busy = true;
    var queue = picked.slice(), replace = $('replaceExisting').checked ? '1' : '0';
    var count = { added: 0, replaced: 0, skipped: 0, failed: 0 }, failures = [], done = 0, stop = false;
    var bar = $('uploadProgress');
    $('uploadProgressWrap').hidden = false;
    $('startUpload').disabled = true;
    $('pickFiles').disabled = $('pickFolder').disabled = true;
    window.onbeforeunload = function(){ return 'The upload is still running.'; };

    function status(){
      $('uploadResult').textContent = 'Uploading ' + Math.min(done + 1, queue.length) + ' of ' + queue.length + '…';
    }
    function finish(){
      busy = false;
      window.onbeforeunload = null;
      bar.style.width = '100%';
      bar.classList.toggle('bg-danger', count.failed > 0);
      var box = $('uploadResult');
      box.innerHTML = '';
      var p = document.createElement('p');
      p.className = 'mb-1 fw-semibold';
      p.textContent = count.added + ' added, ' + count.replaced + ' replaced, ' + count.skipped + ' skipped (already here), ' + count.failed + ' failed.';
      box.appendChild(p);
      if(failures.length){
        var ul = document.createElement('ul');
        ul.className = 'text-danger ps-3 mb-1';
        failures.forEach(function(f){ ul.appendChild(li(f)); });
        box.appendChild(ul);
      }
      var a = document.createElement('a');
      a.href = window.location.pathname;
      a.className = 'btn btn-sm btn-outline-primary mt-1';
      a.textContent = 'Reload to see the files';
      box.appendChild(a);
      picked = [];
      $('pickFiles').disabled = $('pickFolder').disabled = false;
      refresh();
    }
    function next(){
      if(stop || done >= queue.length){ finish(); return; }
      var file = queue[done], path = targetPath(file);
      status();
      if(maxBytes && file.size > maxBytes){
        count.failed++; failures.push(path + ': too large for the server (' + human(file.size) + ')');
        done++; bar.style.width = (100 * done / queue.length) + '%'; next(); return;
      }
      var form = new FormData();
      form.append('token', panel.dataset.token);
      form.append('deliverable_id', panel.dataset.id);
      form.append('rel_path', path);
      form.append('replace', replace);
      form.append('file', file, file.name);
      fetch(panel.dataset.url, { method: 'POST', body: form, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function(res){
          return res.json().catch(function(){ return { ok: false, message: 'Unexpected server reply (HTTP ' + res.status + ').' }; })
            .then(function(body){ body._status = res.status; return body; });
        })
        .then(function(body){
          if(body.ok && count[body.status] !== undefined){ count[body.status]++; }
          else {
            count.failed++; failures.push(path + ': ' + (body.message || 'failed'));
            if(body._status === 401 || body._status === 403){ stop = true; failures.push('Stopped: ' + (body.message || 'not allowed') + ' The remaining files were not sent.'); }
          }
        })
        .catch(function(){ count.failed++; failures.push(path + ': network error'); })
        .then(function(){ done++; bar.style.width = (100 * done / queue.length) + '%'; next(); });
    }
    next();
  });
})();
</script>
<script>
// New password for a reviewer account: generated in the browser (crypto), shown, copied, saved over AJAX
(function(){
  'use strict';
  var modalEl = document.getElementById('viewerPasswordModal');
  if(!modalEl){ return; }
  var $ = function(id){ return document.getElementById(id); };
  var form = $('viewerPasswordForm'), input = $('vpPassword'), save = $('vpSave'), current = null;
  var LOWER = 'abcdefghijkmnopqrstuvwxyz', UPPER = 'ABCDEFGHJKLMNPQRSTUVWXYZ', DIGIT = '23456789', SYMBOL = '!@#$*-_+=?';

  function randomBelow(n){                       // unbiased integer in [0, n)
    var buf = new Uint32Array(1), limit = Math.floor(4294967296 / n) * n;
    do { window.crypto.getRandomValues(buf); } while(buf[0] >= limit);
    return buf[0] % n;
  }
  function pick(set){ return set.charAt(randomBelow(set.length)); }
  function generate(){
    var all = LOWER + UPPER + DIGIT + SYMBOL, chars = [pick(LOWER), pick(UPPER), pick(DIGIT), pick(SYMBOL)];
    while(chars.length < 16){ chars.push(pick(all)); }
    for(var i = chars.length - 1; i > 0; i--){ var j = randomBelow(i + 1), t = chars[i]; chars[i] = chars[j]; chars[j] = t; }
    return chars.join('');
  }
  function problem(p){                           // same rule as the server
    if(p.length < 12 || p.length > 64){ return 'Use 12 to 64 characters.'; }
    if(/[^\x21-\x7E]/.test(p)){ return 'Use letters, digits and symbols only: no spaces or accented letters.'; }
    if(/[<>%&"'\\]/.test(p)){ return 'These characters cannot be used: < > % & " \' \\'; }
    if(!/[a-z]/.test(p) || !/[A-Z]/.test(p) || !/[0-9]/.test(p) || !/[^A-Za-z0-9]/.test(p)){ return 'Mix upper- and lower-case letters, digits and at least one symbol.'; }
    return '';
  }
  function show(el, text){ el.textContent = text || ''; el.classList.toggle('d-none', !text); }
  function editable(on){
    input.readOnly = !on;
    $('vpGenerate').classList.toggle('d-none', !on);
    save.classList.toggle('d-none', !on);
    $('vpClose').textContent = on ? 'Cancel' : 'Done';
  }

  document.addEventListener('click', function(e){
    var btn = e.target.closest('.js-viewer-password');
    if(!btn){ return; }
    current = btn;
    $('vpName').textContent = btn.dataset.name;
    $('vpEmail').textContent = btn.dataset.email;
    $('vpShared').classList.toggle('d-none', btn.dataset.shared !== '1');
    $('vpPersonal').classList.toggle('d-none', btn.dataset.shared === '1');
    show($('vpError')); show($('vpDone'));
    $('vpCopyText').textContent = 'Copy';
    editable(true);
    save.disabled = false;
    input.value = generate();
    bootstrap.Modal.getOrCreateInstance(modalEl).show();
  });
  modalEl.addEventListener('shown.bs.modal', function(){ input.focus(); input.select(); });
  modalEl.addEventListener('hide.bs.modal', function(){ input.value = ''; current = null; });   // nothing left in the page once it closes

  $('vpGenerate').addEventListener('click', function(){ input.value = generate(); show($('vpError')); $('vpCopyText').textContent = 'Copy'; });
  input.addEventListener('input', function(){ show($('vpError')); $('vpCopyText').textContent = 'Copy'; });
  $('vpCopy').addEventListener('click', function(){
    var done = function(){ $('vpCopyText').textContent = 'Copied'; };
    var fallback = function(){ input.select(); try { document.execCommand('copy'); done(); } catch(err){} };
    if(navigator.clipboard && window.isSecureContext){ navigator.clipboard.writeText(input.value).then(done, fallback); } else { fallback(); }
  });

  form.addEventListener('submit', function(e){
    e.preventDefault();
    if(!current || input.readOnly){ return; }
    var p = input.value, err = problem(p);
    if(err){ show($('vpError'), err); input.focus(); return; }
    var data = new FormData();
    data.append('token', modalEl.dataset.token);
    data.append('deliverable_id', modalEl.dataset.deliverable);
    data.append('user_id', current.dataset.user);
    data.append('password', p);
    save.disabled = true;
    show($('vpError'));
    fetch(modalEl.dataset.url, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function(res){ return res.json().catch(function(){ return { ok: false, message: 'Your session may have expired. Reload the page and try again.' }; }); })
      .then(function(res){
        if(res.ok){ show($('vpDone'), res.message); editable(false); }
        else { show($('vpError'), res.message || 'The password could not be saved.'); save.disabled = false; }
      })
      .catch(function(){ show($('vpError'), 'The password could not be saved. Check your connection and try again.'); save.disabled = false; });
  });
})();
</script>
</body>
</html>
