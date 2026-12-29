<?php defined('BASEPATH') OR exit('No direct script access allowed'); ?>
<?php $has_dash = isset($dash) && is_array($dash); ?>
<!DOCTYPE html>
<html lang="en" class="light-style layout-menu-fixed" dir="ltr"
      data-theme="theme-default" data-assets-path="<?=base_url();?>assets/"
      data-template="horizontal-menu-template-no-customizer">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />
  <title><?=$title;?></title>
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
  <?php if($has_dash): ?>
  <link rel="stylesheet" href="<?=asset_url('css/fms-dashboard.css');?>" />
  <?php else: ?>
  <link rel="stylesheet" href="<?=asset_url('vendor/libs/apex-charts/apex-charts.css');?>" />
  <?php endif; ?>
  <script src="<?=asset_url('vendor/js/helpers.js');?>"></script>
  <script src="<?=asset_url('js/config.js');?>"></script>
</head>
<body>
<div class="layout-wrapper layout-navbar-full layout-horizontal layout-without-menu">
  <div class="layout-container">
    <?php include("navbar.php"); ?>
    <div class="layout-page">
      <div class="content-wrapper">
        <?php include("menu.php"); ?>

        <div class="container-xxl flex-grow-1 container-p-y">

          <?php
          // ── Helpers ──────────────────────────────────────────────────
          $fname      = $this->session->userdata('fms_fname');
          $partner    = $this->session->userdata('fms_partner') ?: 'GREATER';
          $role_label = isset($role_label) ? $role_label : ucwords(str_replace('_',' ',$role));

          // Role badge colour
          $role_color = 'secondary';
          $role_icon  = 'ti-user';
          if($this->auth_manager->is_super_admin()){ $role_color='danger';  $role_icon='ti-shield-check'; }
          elseif($this->auth_manager->is_admin())  { $role_color='warning'; $role_icon='ti-settings';     }
          elseif($this->auth_manager->is_coordinator()){ $role_color='info'; $role_icon='ti-user-check';  }
          ?>

          <!-- ═══════════════════════════════════════════════════════
               WELCOME BANNER
          ════════════════════════════════════════════════════════════ -->
          <div class="card mb-4 border-0" style="background:linear-gradient(135deg,#667eea 0%,#764ba2 100%);">
            <div class="card-body py-4">
              <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
                <div class="text-white">
                  <h4 class="mb-1 fw-bold text-white">Welcome back, <?=htmlspecialchars($fname);?>! 👋</h4>
                  <p class="mb-2 opacity-75"><?=htmlspecialchars($partner);?> · ERASMUS+ GREATER Project</p>
                  <span class="badge bg-white text-dark px-3 py-1 rounded-pill">
                    <i class="ti <?=$role_icon;?> me-1"></i><?=htmlspecialchars($role_label);?>
                  </span>
                </div>
                <div class="text-center d-none d-md-block">
                  <img src="<?=base_url();?>assets/img/illustrations/card-advance-sale.png"
                       height="110" alt="dashboard" style="opacity:.9" />
                </div>
              </div>
            </div>
          </div>

<?php if($has_dash):
  /* ═══════════════════════════════════════════════════════════════
     SUPER ADMIN / ADMIN (whole project) and COORDINATOR (own partner)
     ═══════════════════════════════════════════════════════════════ */
  $all    = $dash['all'];
  $c      = $dash['counts'];
  $period = $dash['period'];
  $e      = function($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
  $plural = function($n, $one, $many = NULL){ return number_format($n) . ' ' . ($n == 1 ? $one : ($many ?: $one . 's')); };

  // Card shell: title, one-line description, optional headline figure
  $card_open = function($title, $sub, $icon, $figure = NULL) use ($e){
    return '<div class="card border-0 shadow-sm h-100 dash-card"><div class="card-header d-flex justify-content-between align-items-start gap-3">'
      . '<div><h6 class="dash-card-title"><i class="ti ' . $e($icon) . ' me-2 text-muted" aria-hidden="true"></i>' . $e($title) . '</h6>'
      . ($sub !== '' ? '<p class="dash-card-sub">' . $e($sub) . '</p>' : '') . '</div>'
      . ($figure !== NULL ? '<div class="dash-figure text-end">' . $figure . '</div>' : '')
      . '</div><div class="card-body">';
  };
  $card_close = '</div></div>';

  $deliverables = $dash['deliverables'] ?? array();
  if($all){
    $tiles = array(
      array('Users',       $c['users'],       'ti-users',       'primary', $c['users_active'] . ' active · ' . $c['users_recent'] . ' signed in during the last 30 days'),
      array('Partners',    $c['partners'],    'ti-building',    'success', 'Active institutions'),
      array('Timesheets',  $c['timesheets'],  'ti-clock',       'info',    $c['timesheets_waiting'] . ' awaiting approval'),
      array('Expenses',    $c['expenses'],    'ti-receipt',     'warning', $c['expenses_waiting'] . ' awaiting approval'),
      array('Other Files', $c['other_files'], 'ti-folders', 'danger',  'Uploaded files'),
    );
    if($deliverables){
      $d_files = array_sum(array_column($deliverables, 'files'));
      $d_people = array_sum(array_column($deliverables, 'people'));
      $tiles[] = array('Deliverables', count($deliverables), 'ti-books', 'secondary',
        $plural($d_files, 'file') . ' · ' . $plural($d_people, 'person', 'people') . ' with access');
    }
  } else {
    $tiles = array(
      array('Institution Members', $c['users'],              'ti-users',       'primary', 'Your institution'),
      array('Timesheets',          $c['timesheets'],         'ti-clock',       'info',    'Institution total'),
      array('Pending Approval',    $c['timesheets_waiting'], 'ti-hourglass', 'danger',  'Timesheets awaiting your review'),
      array('Expenses',            $c['expenses'],           'ti-receipt',     'warning', $c['expenses_waiting'] . ' awaiting approval'),
      array('Other Files',         $c['other_files'],        'ti-folders', 'success', 'Your uploads'),
    );
  }
?>
        <div class="dash">

          <!-- ═══════ STAT CARDS (now) ═══════ -->
          <div class="row g-4 mb-4">
            <?php foreach($tiles as $t): ?>
            <div class="col-6 col-xl">
              <div class="card h-100 border-0 shadow-sm">
                <div class="card-body p-3">
                  <div class="d-flex align-items-center gap-3">
                    <div class="avatar avatar-md flex-shrink-0">
                      <span class="avatar-initial rounded-circle bg-label-<?=$t[3];?>">
                        <i class="ti <?=$t[2];?> fs-5"></i>
                      </span>
                    </div>
                    <div>
                      <p class="mb-0 small text-muted"><?=$e($t[0]);?></p>
                      <h4 class="mb-0 fw-bold"><?=number_format($t[1]);?></h4>
                    </div>
                  </div>
                  <p class="mt-2 mb-0 small text-muted"><?=$e($t[4]);?></p>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>

          <!-- ═══════ WAITING FOR APPROVAL (+ deliverables) ═══════ -->
          <div class="row g-4 mb-4">
          <?php if($all): ?>
            <div class="<?=$deliverables ? 'col-xl-7' : 'col-12';?>">
              <?php $w_total = 0; foreach($dash['waiting'] as $w) $w_total += $w['timesheets'] + $w['expenses'] + $w['reports']; ?>
              <?=$card_open('Waiting for approval', 'Everything submitted and not yet approved or rejected, per partner.', 'ti-hourglass',
                  $w_total ? number_format($w_total) . ' <small>' . ($w_total == 1 ? 'item' : 'items') . '</small>' : NULL);?>
                <?php if(!$dash['waiting']): ?>
                  <p class="dash-empty"><i class="ti ti-circle-check me-1 text-success" aria-hidden="true"></i>Nothing is waiting for approval.</p>
                <?php else: ?>
                  <div class="table-responsive">
                    <table class="table table-sm dash-table mb-0">
                      <thead><tr>
                        <th scope="col">Partner</th>
                        <th scope="col" class="text-end"><a href="<?=site_url('timesheets');?>">Timesheets</a></th>
                        <th scope="col" class="text-end"><a href="<?=site_url('expenses');?>">Expenses</a></th>
                        <th scope="col" class="text-end"><a href="<?=site_url('monthlyReports');?>">Monthly reports</a></th>
                      </tr></thead>
                      <tbody>
                      <?php foreach($dash['waiting'] as $w): ?>
                        <tr>
                          <th scope="row" title="<?=$e($w['title']);?>"><?=$e($w['label']);?></th>
                          <?php foreach(array('timesheets', 'expenses', 'reports') as $k): ?>
                          <td class="text-end<?=$w[$k] ? ' fw-semibold' : ' text-muted';?>"><?=number_format($w[$k]);?></td>
                          <?php endforeach; ?>
                        </tr>
                      <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              <?=$card_close;?>
            </div>
            <?php if($deliverables): ?>
            <div class="col-xl-5">
              <?=$card_open('Project deliverables', 'Opened and downloaded by the people they are shared with.', 'ti-books');?>
                <ul class="dash-list">
                  <?php foreach($deliverables as $d): ?>
                  <li>
                    <span class="dash-list-main">
                      <a href="<?=site_url('deliverables/' . rawurlencode($d['code']));?>"><?=$e($d['code']);?></a> <?=$e($d['title']);?>
                      <span class="dash-list-meta"><?=$plural((int)$d['files'], 'file');?> · <?=$e(dash_bytes($d['bytes']));?> · <?=$plural((int)$d['people'], 'person', 'people');?> with access</span>
                    </span>
                    <span class="text-end">
                      <span class="dash-pill" title="Times the page was opened"><i class="ti ti-eye" aria-hidden="true"></i> <?=number_format((int)$d['views']);?> <span class="visually-hidden">opened</span></span>
                      <span class="dash-pill" title="ZIP downloads"><i class="ti ti-file-zip" aria-hidden="true"></i> <?=number_format((int)$d['zips']);?> <span class="visually-hidden">ZIP downloads</span></span>
                      <span class="dash-list-meta"><?=$d['last_view'] ? 'Last opened ' . $e(date('j M Y', strtotime($d['last_view']))) : 'Not opened yet';?></span>
                    </span>
                  </li>
                  <?php endforeach; ?>
                </ul>
              <?=$card_close;?>
            </div>
            <?php endif; ?>
          <?php else: ?>
            <div class="col-12">
              <?=$card_open('Waiting for your approval', 'Timesheets of your institution that are submitted and not yet approved, oldest first.', 'ti-hourglass',
                  $c['timesheets_waiting'] ? number_format($c['timesheets_waiting']) . ' <small>' . ($c['timesheets_waiting'] == 1 ? 'timesheet' : 'timesheets') . '</small>' : NULL);?>
                <?php if(!$dash['waiting_timesheets']): ?>
                  <p class="dash-empty"><i class="ti ti-circle-check me-1 text-success" aria-hidden="true"></i>No timesheet is waiting for your approval.</p>
                <?php else: ?>
                  <ul class="dash-list">
                    <?php foreach($dash['waiting_timesheets'] as $t): ?>
                    <li>
                      <span class="dash-list-main">
                        <strong><?=$e(trim($t['first_name'] . ' ' . $t['last_name']) ?: 'Unknown person');?></strong> · <?=$e(date('F Y', mktime(0, 0, 0, (int)$t['month'], 1, (int)$t['year'])));?>
                        <span class="dash-list-meta"><?=$e(dash_fmt('hours', $t['hours']));?> · submitted <?=$e(date('j M Y', strtotime($t['submitted'])));?></span>
                      </span>
                      <a class="btn btn-sm btn-outline-primary" href="<?=site_url('viewTimesheet/' . (int)$t['timesheet_id']);?>">Review</a>
                    </li>
                    <?php endforeach; ?>
                  </ul>
                  <?php if($c['timesheets_waiting'] > count($dash['waiting_timesheets'])): ?>
                    <p class="dash-note"><a href="<?=site_url('timesheets');?>">See all <?=number_format($c['timesheets_waiting']);?> on Timesheets</a></p>
                  <?php endif; ?>
                  <?php if($c['timesheets_waiting'] > 1): ?>
                    <p class="dash-note"><i class="ti ti-user-check me-1" aria-hidden="true"></i><a href="<?=site_url('timesheets');?>#approve-by-person">Approve by person</a>: all waiting timesheets of one staff member in one step.</p>
                  <?php endif; ?>
                <?php endif; ?>
                <?php if($c['expenses_waiting']): ?>
                  <p class="dash-note"><i class="ti ti-receipt me-1" aria-hidden="true"></i><?=$plural($c['expenses_waiting'], 'expense');?> of your institution <?=$c['expenses_waiting'] == 1 ? 'awaits' : 'await';?> approval by the project administrators.</p>
                <?php endif; ?>
              <?=$card_close;?>
            </div>
          <?php endif; ?>
          </div>

          <!-- ═══════ PERIOD FILTER: scopes every chart below ═══════ -->
          <form class="dash-filter" method="get" action="<?=base_url();?>">
            <h5 class="fw-semibold">Activity</h5>
            <label for="dashPeriod" class="small text-muted mb-0">Period</label>
            <select id="dashPeriod" name="period" class="form-select form-select-sm">
              <?php foreach($period['options'] as $k => $label): ?>
              <option value="<?=$e($k);?>"<?=$k === $period['key'] ? ' selected' : '';?>><?=$e($label);?></option>
              <?php endforeach; ?>
            </select>
            <noscript><button type="submit" class="btn btn-sm btn-primary">Show</button></noscript>
            <span class="small text-muted"><?=$e($period['label']);?><?=$all ? ' · all partners' : ' · your institution';?></span>
          </form>

          <?php
          $months = $period['months'];
          $ts = $dash['ts_status'];
          $ex = $dash['ex_status'];
          $spend = $dash['spend'];
          $hours_fig = $dash['hours_total'] > 0
            ? $e(dash_fmt('hours', $dash['hours_total'])) . '<br><small>' . $e(dash_fmt('hours', $dash['hours_approved'])) . ' approved</small>'
            : NULL;
          $spend_fig = $spend['count']
            ? $e(dash_fmt('eur', $spend['total'])) . '<br><small>' . $e(dash_fmt('eur', $spend['approved'])) . ' approved</small>'
            : NULL;
          $unconverted = array();
          foreach($spend['unconverted'] as $cur => $u){
            $unconverted[] = $plural($u['count'], 'expense') . ' in ' . ($cur === 'RWF' ? 'RWF without a rate' : $cur) . ' (' . number_format($u['amount'], 2) . ' ' . $cur . ')';
          }
          $spend_note = $unconverted ? '<p class="dash-note"><i class="ti ti-info-circle me-1" aria-hidden="true"></i>Not counted, as they have no euro value: ' . $e(implode('; ', $unconverted)) . '.</p>' : '';
          ?>

          <!-- Row 1: hours per month + status -->
          <div class="row g-4 mb-4">
            <div class="col-xl-8">
              <?=$card_open('Hours recorded per month', 'Submitted and approved timesheets, by the month of the timesheet.', 'ti-clock-2', $hours_fig);?>
                <?=dash_columns($months, $dash['hours_series'], 'hours', 'No hours recorded in this period.', 'Hours recorded per month');?>
              <?=$card_close;?>
            </div>
            <div class="col-xl-4">
              <?=$card_open('Status', 'Everything in this period, by where it stands.', 'ti-list-check');?>
                <div class="dash-status-block">
                  <div class="dash-status-head"><span>Timesheets</span><a href="<?=site_url('timesheets');?>">Open</a></div>
                  <?php
                  $parts = array(
                    array('label' => 'Approved',          'value' => $ts['approved'],  'color' => '#008a17', 'icon' => 'ti-circle-check'),
                    array('label' => 'Awaiting approval', 'value' => $ts['submitted'], 'color' => '#f2a600', 'icon' => 'ti-clock'),
                    array('label' => 'Rejected',          'value' => $ts['rejected'],  'color' => '#dc3c3d', 'icon' => 'ti-circle-x'),
                  );
                  if($ts['draft']) $parts[] = array('label' => 'Draft', 'value' => $ts['draft'], 'color' => '#a8aaae', 'icon' => 'ti-pencil');
                  echo dash_segments($parts, 'Timesheets in this period', 'No timesheets in this period.');
                  ?>
                </div>
                <div class="dash-status-block">
                  <div class="dash-status-head"><span>Expenses</span><a href="<?=site_url('expenses');?>">Open</a></div>
                  <?=dash_segments(array(
                    array('label' => 'Approved',          'value' => $ex['approved'], 'color' => '#008a17', 'icon' => 'ti-circle-check'),
                    array('label' => 'Awaiting approval', 'value' => $ex['pending'],  'color' => '#f2a600', 'icon' => 'ti-clock'),
                    array('label' => 'Rejected',          'value' => $ex['rejected'], 'color' => '#dc3c3d', 'icon' => 'ti-circle-x'),
                  ), 'Expenses in this period', 'No expenses dated in this period.');?>
                </div>
              <?=$card_close;?>
            </div>
          </div>

          <!-- Row: shares of one whole (donuts) -->
          <?php
          $sh = $dash['shares'];
          $sh_unconverted = array();
          foreach(array($spend['unconverted'], $sh['rejected_unconverted']) as $list){
            foreach($list as $cur => $u){
              if(!isset($sh_unconverted[$cur])) $sh_unconverted[$cur] = array('count' => 0, 'amount' => 0);
              $sh_unconverted[$cur]['count']  += $u['count'];
              $sh_unconverted[$cur]['amount'] += $u['amount'];
            }
          }
          $sh_note = array();
          foreach($sh_unconverted as $cur => $u){
            $sh_note[] = $plural($u['count'], 'expense') . ' in ' . ($cur === 'RWF' ? 'RWF without a rate' : $cur);
          }
          ?>
          <div class="row g-4 mb-4">
            <div class="col-md-6 col-xl-3">
              <?=$card_open('Hours by status', 'Timesheets of this period, rejected ones included.', 'ti-chart-donut');?>
                <?=dash_donut(array(
                  array('label' => 'Approved',          'value' => $sh['hours_status']['approved'],  'color' => '#008a17', 'icon' => 'ti-circle-check', 'keep' => TRUE),
                  array('label' => 'Awaiting approval', 'value' => $sh['hours_status']['submitted'], 'color' => '#f2a600', 'icon' => 'ti-clock',        'keep' => TRUE),
                  array('label' => 'Rejected',          'value' => $sh['hours_status']['rejected'],  'color' => '#dc3c3d', 'icon' => 'ti-circle-x',     'keep' => TRUE),
                ), 'hours', 'No hours recorded in this period.', 'hours');?>
              <?=$card_close;?>
            </div>
            <div class="col-md-6 col-xl-3">
              <?=$card_open('Spending by status', 'Expenses dated in this period, in euro.', 'ti-currency-euro');?>
                <?=dash_donut(array(
                  array('label' => 'Approved',          'value' => $spend['approved'],     'color' => '#008a17', 'icon' => 'ti-circle-check', 'keep' => TRUE),
                  array('label' => 'Awaiting approval', 'value' => $spend['pending'],      'color' => '#f2a600', 'icon' => 'ti-clock',        'keep' => TRUE),
                  array('label' => 'Rejected',          'value' => $sh['spend_rejected'],  'color' => '#dc3c3d', 'icon' => 'ti-circle-x',     'keep' => TRUE),
                ), 'eur', 'No expenses dated in this period.', 'in euro');?>
                <?php if($sh_note): ?>
                  <p class="dash-note"><i class="ti ti-info-circle me-1" aria-hidden="true"></i>Not counted, as they have no euro value: <?=$e(implode('; ', $sh_note));?>.</p>
                <?php endif; ?>
              <?=$card_close;?>
            </div>
            <div class="col-md-6 col-xl-3">
              <?=$card_open('Hours by staff category', 'Submitted and approved timesheets.', 'ti-id-badge-2');?>
                <?php
                $cat_colors = array('Senior Lecturer / Professor' => '#257de0', 'Junior Lecturer / Research assistant' => '#f47230',
                  'Technician' => '#00b894', 'Administrative' => '#6a4ce2', 'Other' => '#a8aaae');
                $cat_parts = array();
                foreach($sh['hours_category'] as $label => $v) $cat_parts[] = array('label' => $label, 'value' => $v, 'color' => $cat_colors[$label]);
                echo dash_donut($cat_parts, 'hours', 'No hours recorded in this period.', 'hours');
                ?>
              <?=$card_close;?>
            </div>
            <div class="col-md-6 col-xl-3">
              <?=$card_open($all ? 'Other Files by type' : 'Your Other Files by type', $all ? 'Files uploaded in this period.' : 'Files you uploaded in this period.', 'ti-files');?>
                <?php
                $type_colors = array('Word' => '#257de0', 'Excel' => '#00b894', 'PDF' => '#6a4ce2', 'PowerPoint' => '#f47230', 'Other' => '#a8aaae');
                $type_parts = array();
                foreach($sh['files_type'] as $label => $v) $type_parts[] = array('label' => $label, 'value' => $v, 'color' => $type_colors[$label]);
                echo dash_donut($type_parts, 'count', 'No files uploaded in this period.', $sh['files_type'] && array_sum($sh['files_type']) == 1 ? 'file' : 'files');
                ?>
              <?=$card_close;?>
            </div>
          </div>

          <!-- Row 2: hours by work package + by partner / person -->
          <div class="row g-4 mb-4">
            <div class="col-xl-6">
              <?=$card_open('Hours by work package', 'Submitted and approved timesheets.', 'ti-stack-2');?>
                <?=dash_bar_list($dash['hours_wp'], 'hours', 'No hours recorded in this period.');?>
              <?=$card_close;?>
            </div>
            <div class="col-xl-6">
              <?=$card_open($all ? 'Hours by partner' : 'Hours by person', $all ? 'Submitted and approved timesheets, largest first.' : 'Your institution’s members, largest first.', $all ? 'ti-building' : 'ti-users');?>
                <?=dash_bar_list($dash['hours_who'], 'hours', $all ? 'No hours recorded in this period.' : 'Your institution has no members with timesheets yet.');?>
                <?php if($dash['hours_outside']):
                  $names = $dash['hours_outside'];
                  $shown = array_slice($names, 0, 4);
                  $more  = count($names) - count($shown);
                  $list  = $more > 0 ? implode(', ', $shown) . ' and ' . $more . ' more' : (count($shown) > 1 ? implode(', ', array_slice($shown, 0, -1)) . ' and ' . end($shown) : $shown[0]); ?>
                  <p class="dash-note"><i class="ti ti-info-circle me-1" aria-hidden="true"></i><?=$e($list);?> <?=count($names) == 1 ? 'has' : 'have';?> hours only in months outside this period. <a href="<?=site_url('?period=all');?>">Show the whole project</a></p>
                <?php endif; ?>
              <?=$card_close;?>
            </div>
          </div>

          <!-- Row 3: spending (+ files for a coordinator) -->
          <div class="row g-4 mb-4">
            <?php if($all): ?>
            <div class="col-xl-4">
              <?=$card_open('Spending by partner', 'Pending and approved expenses, in euro.', 'ti-building-bank', $spend_fig);?>
                <?=dash_bar_list($dash['spend_partner'], 'eur', 'No expenses dated in this period.');?>
                <?=$spend_note;?>
              <?=$card_close;?>
            </div>
            <?php endif; ?>
            <div class="col-xl-4">
              <?=$card_open('Spending by work package', 'Pending and approved expenses, in euro.', 'ti-stack-2', $all ? NULL : $spend_fig);?>
                <?=dash_bar_list($dash['spend_wp'], 'eur', 'No expenses dated in this period.');?>
                <?=$all ? '' : $spend_note;?>
              <?=$card_close;?>
            </div>
            <div class="col-xl-4">
              <?=$card_open('Spending by category', 'Pending and approved expenses, in euro, largest first.', 'ti-tags');?>
                <?=dash_bar_list($dash['spend_cat'], 'eur', 'No expenses dated in this period.');?>
              <?=$card_close;?>
            </div>
            <?php if(!$all): ?>
            <div class="col-xl-4">
              <?=$card_open('Your Other Files by work package', 'Files you uploaded in this period.', 'ti-folders', $dash['files_total'] ? number_format($dash['files_total']) . ' <small>' . ($dash['files_total'] == 1 ? 'file' : 'files') . '</small>' : NULL);?>
                <?=dash_bar_list($dash['files_wp'], 'count', 'No files uploaded in this period.');?>
              <?=$card_close;?>
            </div>
            <?php endif; ?>
          </div>

          <!-- Row 4: timesheet coverage -->
          <div class="row g-4 mb-4">
            <div class="col-12">
              <?=$card_open('Timesheet coverage',
                  ($all ? 'Hours per partner and month' : 'Hours per person and month') . ', from submitted and approved timesheets. A blank cell means no timesheet for that month.',
                  'ti-calendar-stats');?>
                <?=dash_heatmap($dash['heat'], $months, $all ? 'Partner' : 'Person', $all ? 'No partners yet.' : 'Your institution has no members yet.');?>
              <?=$card_close;?>
            </div>
          </div>

          <?php if($all): ?>
          <!-- Row 5: files + sign-ins -->
          <div class="row g-4 mb-4">
            <div class="col-xl-6">
              <?=$card_open('Other Files by work package', 'Files uploaded in this period.', 'ti-folders', $dash['files_total'] ? number_format($dash['files_total']) . ' <small>' . ($dash['files_total'] == 1 ? 'file' : 'files') . '</small>' : NULL);?>
                <?=dash_bar_list($dash['files_wp'], 'count', 'No files uploaded in this period.');?>
              <?=$card_close;?>
            </div>
            <div class="col-xl-6">
              <?php $si = $dash['signins']; ?>
              <?=$card_open('Sign-ins per month', 'How much the FMS is used.', 'ti-login',
                  $si['total'] ? number_format($si['total']) . '<br><small>by ' . $plural($si['people'], 'person', 'people') . '</small>' : NULL);?>
                <?=dash_columns($months, $si['series'], 'count', 'Nobody signed in during this period.', 'Sign-ins per month');?>
              <?=$card_close;?>
            </div>
          </div>
          <?php endif; ?>

        </div><!-- /.dash -->

<?php else: ?>
          <!-- ═══════════════════════════════════════════════════════
               MEMBER
          ════════════════════════════════════════════════════════════ -->
          <div class="row g-4 mb-4">
            <?php
            $total_ts    = $total_timesheets    ?? 0;
            $approved_ts = $approved_timesheets ?? 0;
            $pending_ts  = $pending_timesheets  ?? 0;
            $pct = $total_ts > 0 ? round($approved_ts / $total_ts * 100) : 0;
            ?>
            <div class="col-md-4">
              <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                  <div class="d-flex align-items-center gap-3">
                    <div class="avatar avatar-md flex-shrink-0">
                      <span class="avatar-initial rounded-circle bg-label-primary">
                        <i class="ti ti-clock fs-5"></i>
                      </span>
                    </div>
                    <div>
                      <p class="mb-0 small text-muted">My Timesheets</p>
                      <h4 class="mb-0 fw-bold"><?=$total_ts;?></h4>
                    </div>
                  </div>
                  <p class="mt-2 mb-0 small text-muted">Total submitted</p>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                  <div class="d-flex align-items-center gap-3">
                    <div class="avatar avatar-md flex-shrink-0">
                      <span class="avatar-initial rounded-circle bg-label-success">
                        <i class="ti ti-circle-check fs-5"></i>
                      </span>
                    </div>
                    <div>
                      <p class="mb-0 small text-muted">Approved</p>
                      <h4 class="mb-0 fw-bold"><?=$approved_ts;?></h4>
                    </div>
                  </div>
                  <div class="mt-2">
                    <div class="d-flex justify-content-between small text-muted mb-1">
                      <span>Approval rate</span><span><?=$pct;?>%</span>
                    </div>
                    <div class="progress" style="height:5px;">
                      <div class="progress-bar bg-success" style="width:<?=$pct;?>%"></div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
            <div class="col-md-4">
              <div class="card border-0 shadow-sm h-100">
                <div class="card-body p-3">
                  <div class="d-flex align-items-center gap-3">
                    <div class="avatar avatar-md flex-shrink-0">
                      <span class="avatar-initial rounded-circle bg-label-warning">
                        <i class="ti ti-hourglass fs-5"></i>
                      </span>
                    </div>
                    <div>
                      <p class="mb-0 small text-muted">Pending</p>
                      <h4 class="mb-0 fw-bold"><?=$pending_ts;?></h4>
                    </div>
                  </div>
                  <p class="mt-2 mb-0 small text-muted">Awaiting review</p>
                </div>
              </div>
            </div>
          </div>

          <?php
          // Member: simple timesheet donut
          $ts_status = $chart_timesheet_status ?? ['draft'=>0,'submitted'=>0,'approved'=>0,'rejected'=>0];
          ?>
          <div class="row g-4 mb-4">
            <div class="col-md-5">
              <div class="card border-0 shadow-sm">
                <div class="card-header border-0 pb-0">
                  <h6 class="mb-0 fw-semibold"><i class="ti ti-clock me-2 text-primary"></i>My Timesheet Status</h6>
                </div>
                <div class="card-body pt-2">
                  <div id="chartTimesheetStatus"></div>
                </div>
              </div>
            </div>
            <div class="col-md-7">
              <div class="card border-0 shadow-sm h-100">
                <div class="card-header border-0 pb-0">
                  <h6 class="mb-0 fw-semibold"><i class="ti ti-info-circle me-2 text-info"></i>Quick Guide</h6>
                </div>
                <div class="card-body">
                  <ul class="list-unstyled mb-0">
                    <li class="mb-2"><i class="ti ti-circle-check text-success me-2"></i>Submit your timesheet each month via <strong>Timesheets</strong></li>
                    <li class="mb-2"><i class="ti ti-circle-check text-success me-2"></i>Your coordinator will review and approve it</li>
                    <li class="mb-2"><i class="ti ti-circle-check text-success me-2"></i>Check your approval status in the Timesheets list</li>
                    <li><i class="ti ti-circle-check text-success me-2"></i>Contact your coordinator for any queries</li>
                  </ul>
                </div>
              </div>
            </div>
          </div>
<?php endif; ?>

        </div><!-- /container -->

        <!-- Footer -->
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

<!-- JS -->
<script src="<?=asset_url('vendor/libs/jquery/jquery.js');?>"></script>
<script src="<?=asset_url('vendor/libs/popper/popper.js');?>"></script>
<script src="<?=asset_url('vendor/js/bootstrap.js');?>"></script>
<script src="<?=asset_url('vendor/libs/perfect-scrollbar/perfect-scrollbar.js');?>"></script>
<script src="<?=asset_url('vendor/libs/node-waves/node-waves.js');?>"></script>
<script src="<?=asset_url('vendor/js/menu.js');?>"></script>
<?php if(!$has_dash): ?>
<script src="<?=asset_url('vendor/libs/apex-charts/apexcharts.js');?>"></script>
<?php endif; ?>
<script src="<?=base_url();?>assets/js/main.js?v=<?=filemtime(FCPATH.'assets/js/main.js');?>"></script>

<?php if($has_dash): ?>
<script>
// The period select reloads the dashboard for the chosen period
(function(){
  var select = document.getElementById('dashPeriod');
  if(select){ select.addEventListener('change', function(){ select.form.submit(); }); }
  // Charts wider than their card open on the latest months
  document.querySelectorAll('.dash-cols-wrap, .dash-heat-wrap').forEach(function(el){
    if(el.scrollWidth > el.clientWidth){ el.scrollLeft = el.scrollWidth; }
  });
})();
</script>
<?php else: ?>
<script>
// Member: timesheet status donut
new ApexCharts(document.querySelector('#chartTimesheetStatus'), {
  chart:   { type:'donut', height: 180, sparkline:{enabled:true} },
  labels:  ['Draft','Submitted','Approved','Rejected'],
  series:  [<?=(int)$ts_status['draft'];?>, <?=(int)$ts_status['submitted'];?>, <?=(int)$ts_status['approved'];?>, <?=(int)$ts_status['rejected'];?>],
  colors:  ['#a8b1c5','#696cff','#28a745','#dc3545'],
  legend:  { show: false },
  dataLabels: { enabled: true, formatter: function(val){ return Math.round(val)+'%'; } },
  plotOptions: { pie:{ donut:{ size:'72%' } } },
  tooltip: { y:{ formatter: function(v){ return v + ' records'; } } }
}).render();
</script>
<?php endif; ?>
</body>
</html>
