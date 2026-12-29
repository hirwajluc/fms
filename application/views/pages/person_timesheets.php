<!DOCTYPE html>

<html
  lang="en"
  class="light-style layout-menu-fixed"
  dir="ltr"
  data-theme="theme-default"
  data-assets-path="<?=base_url();?>assets/"
  data-template="horizontal-menu-template-no-customizer">
  <head>
    <meta charset="utf-8" />
    <meta
      name="viewport"
      content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />

    <title><?=$title;?></title>

    <meta name="description" content="" />

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?=base_url();?>assets/img/favicon/favicon.ico" />

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link
      href="https://fonts.googleapis.com/css2?family=Public+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;1,300;1,400;1,500;1,600;1,700&display=swap"
      rel="stylesheet" />

    <!-- Icons -->
    <link rel="stylesheet" href="<?=asset_url('vendor/fonts/fontawesome.css');?>" />
    <link rel="stylesheet" href="<?=asset_url('vendor/fonts/tabler-icons.css');?>" />
    <link rel="stylesheet" href="<?=asset_url('vendor/fonts/flag-icons.css');?>" />

    <!-- Core CSS -->
    <link rel="stylesheet" href="<?=asset_url('vendor/css/rtl/core.css');?>" />
    <link rel="stylesheet" href="<?=asset_url('vendor/css/rtl/theme-default.css');?>" />
    <link rel="stylesheet" href="<?=asset_url('css/demo.css');?>" />

    <!-- Vendors CSS -->
    <link rel="stylesheet" href="<?=asset_url('vendor/libs/perfect-scrollbar/perfect-scrollbar.css');?>" />
    <link rel="stylesheet" href="<?=asset_url('vendor/libs/node-waves/node-waves.css');?>" />
    <link rel="stylesheet" href="<?=asset_url('vendor/libs/typeahead-js/typeahead.css');?>" />

    <!-- Page CSS -->
    <style>
              .ps-grid td, .ps-grid th { white-space: nowrap; }
              .ps-grid .ps-num { text-align: right; font-variant-numeric: tabular-nums; }
              .ps-grid tr.ps-year td { background: #f6f7fb; font-weight: 600; }
              .ps-grid tbody th { text-transform: none; letter-spacing: normal; font-size: inherit; }
              .ps-month { border: 1px solid #e6e8ee; border-radius: .375rem; margin-bottom: .75rem; }
              .ps-month > summary { cursor: pointer; padding: .75rem 1rem; display: flex; flex-wrap: wrap; align-items: baseline; gap: .25rem 1rem; list-style: none; }
              .ps-month > summary::-webkit-details-marker { display: none; }
              .ps-month > summary::before { content: '\25B8'; color: #8a8d93; }
              .ps-month[open] > summary::before { content: '\25BE'; }
              .ps-month > summary .ps-meta { color: #8a8d93; font-size: .8125rem; }
              .ps-month .table { margin-bottom: 0; }
              .ps-month .ps-body { padding: 0 1rem 1rem; }
    </style>

    <!-- Helpers -->
    <script src="<?=asset_url('vendor/js/helpers.js');?>"></script>

    <!--? Config:  Mandatory theme config file contain global vars & default theme options, Set your preferred theme option in this file.  -->
    <script src="<?=asset_url('js/config.js');?>"></script>
  </head>

  <body>
    <!-- Layout wrapper -->
    <div class="layout-wrapper layout-navbar-full layout-horizontal layout-without-menu">
      <div class="layout-container">
        <!-- Navbar -->
        <?php include("navbar.php");?>
        <!-- / Navbar -->

        <!-- Layout container -->
        <div class="layout-page">
          <!-- Content wrapper -->
          <div class="content-wrapper">
            <!-- Menu -->
            <?php include("menu.php");?>
            <!-- / Menu -->

            <!-- Content -->
            <?php
              $e     = function($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
              $h     = function($x){ return number_format((float)$x, 2); };
              $codes = array_keys($wp_names);
              $uid   = (int)$person['user_id'];
              $link  = function($y) use ($uid){ return base_url('personTimesheets/' . $uid) . '?year=' . $y; };
              $multi_year = $year === 'all' && count($year_totals) > 1;
            ?>
            <div class="container-xxl flex-grow-1 container-p-y">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <h4 class="fw-bold mb-0">
                  <span class="text-muted fw-light">Timesheets /</span> Approved – <?=$e($person_name);?>
                </h4>
                <div class="d-flex flex-wrap gap-2">
                  <?php if($months): ?>
                  <a href="<?=base_url('personTimesheetsPDF/' . $uid) . '?year=' . $year;?>" target="_blank" rel="noopener" class="btn btn-info">
                    <i class="ti ti-download me-1"></i> Download PDF
                  </a>
                  <?php endif; ?>
                  <a href="<?=base_url('timesheets');?>" class="btn btn-secondary">
                    <i class="ti ti-arrow-left me-1"></i> Back to Timesheets
                  </a>
                </div>
              </div>

              <!-- Person and period -->
              <div class="card mb-4">
                <div class="card-body d-flex flex-wrap align-items-end gap-3">
                  <?php if($people): ?>
                  <div>
                    <label class="form-label small text-muted mb-1" for="psPerson">Staff member</label>
                    <select class="form-select form-select-sm" id="psPerson" style="min-width:16rem" data-base="<?=base_url('personTimesheets/');?>" data-all="<?=$year === 'all' ? '1' : '0';?>">
                      <?php $listed = FALSE; foreach($people as $pp): $listed = $listed || (int)$pp['user_id'] === $uid; ?>
                      <option value="<?=(int)$pp['user_id'];?>"<?=(int)$pp['user_id'] === $uid ? ' selected' : '';?>><?=$e(trim($pp['first_name'] . ' ' . $pp['last_name']) . ($this->auth_manager->is_admin() && $pp['partner_name'] ? ' (' . $pp['partner_name'] . ')' : ''));?></option>
                      <?php endforeach; ?>
                      <?php if(!$listed): ?>
                      <option value="<?=$uid;?>" selected><?=$e($person_name);?></option>
                      <?php endif; ?>
                    </select>
                  </div>
                  <?php endif; ?>
                  <div>
                    <span class="form-label small text-muted mb-1 d-block" id="psPeriodLabel">Period</span>
                    <div class="btn-group btn-group-sm flex-wrap" role="group" aria-labelledby="psPeriodLabel">
                      <?php foreach($years as $y): ?>
                      <a class="btn btn-outline-primary<?=$year === $y ? ' active' : '';?>"<?=$year === $y ? ' aria-current="page"' : '';?> href="<?=$link($y);?>"><?=$y;?></a>
                      <?php endforeach; ?>
                      <a class="btn btn-outline-primary<?=$year === 'all' ? ' active' : '';?>"<?=$year === 'all' ? ' aria-current="page"' : '';?> href="<?=$link('all');?>">All time</a>
                    </div>
                  </div>
                  <p class="small text-muted mb-0 ms-auto">Only approved timesheets are shown.</p>
                </div>
              </div>

              <?php if(!$months): ?>
              <div class="card">
                <div class="card-body text-center py-5">
                  <i class="ti ti-calendar-stats text-muted" style="font-size:2.5rem" aria-hidden="true"></i>
                  <p class="mt-3 mb-0 text-muted"><?=$e($person_name);?> has no approved timesheet yet.<?=$people ? ' Choose a staff member above to see theirs.' : '';?></p>
                </div>
              </div>
              <?php else: ?>

              <!-- Who and how much -->
              <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                  <h5 class="mb-0">GREATER - Approved Timesheets</h5>
                  <span class="badge bg-success">Approved</span>
                </div>
                <div class="card-body">
                  <div class="row g-3">
                    <div class="col-6 col-md-4 col-xl-2"><p class="mb-1"><strong>Employee:</strong></p><p class="mb-0"><?=$e($person_name);?></p></div>
                    <div class="col-6 col-md-4 col-xl-3"><p class="mb-1"><strong>Organization:</strong></p><p class="mb-0"><?=$e($person['partner_name'] ?: 'N/A');?></p></div>
                    <div class="col-6 col-md-4 col-xl-3"><p class="mb-1"><strong>Staff Category:</strong></p><p class="mb-0"><?=$e(implode(', ', $categories) ?: 'N/A');?></p></div>
                    <div class="col-6 col-md-4 col-xl-2"><p class="mb-1"><strong>Period:</strong></p><p class="mb-0"><?=$e($period_label);?></p></div>
                    <div class="col-6 col-md-4 col-xl-1"><p class="mb-1"><strong>Months:</strong></p><p class="mb-0"><?=count($months);?></p></div>
                    <div class="col-6 col-md-4 col-xl-1"><p class="mb-1"><strong>Total:</strong></p><p class="mb-0 text-primary fw-bold text-nowrap"><?=$h($total_hours);?> h</p></div>
                  </div>
                </div>
              </div>

              <!-- Months x work packages -->
              <div class="card mb-4">
                <div class="card-header">
                  <h5 class="mb-0">Hours by month and work package</h5>
                </div>
                <div class="table-responsive">
                  <table class="table table-sm table-bordered mb-0 ps-grid">
                    <thead class="table-light">
                      <tr>
                        <th scope="col">Month</th>
                        <th scope="col" class="d-none d-lg-table-cell">Staff Category</th>
                        <?php foreach($codes as $c): ?>
                        <th scope="col" class="ps-num" title="<?=$e($wp_names[$c]);?>"><?=$e($c);?></th>
                        <?php endforeach; ?>
                        <th scope="col" class="ps-num">Total</th>
                        <th scope="col" class="position-relative"><span class="visually-hidden">Open the month</span></th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach($months as $i => $m): $next = $months[$i + 1] ?? NULL; ?>
                      <tr>
                        <th scope="row" class="fw-normal"><?=$e($m['label']);?></th>
                        <td class="d-none d-lg-table-cell"><?=$e($m['category'] ?: 'N/A');?></td>
                        <?php foreach($codes as $c): ?>
                        <td class="ps-num"><?=isset($m['by_wp'][$c]) ? $h($m['by_wp'][$c]) : '';?></td>
                        <?php endforeach; ?>
                        <td class="ps-num fw-semibold"><?=$h($m['hours']);?></td>
                        <td><a href="<?=base_url('viewTimesheet/' . $m['timesheet_id']);?>" class="btn btn-sm btn-icon btn-outline-info" title="Open <?=$e($m['label']);?>" aria-label="Open <?=$e($m['label']);?>"><i class="ti ti-eye"></i></a></td>
                      </tr>
                      <?php if($multi_year && (!$next || $next['year'] !== $m['year'])): ?>
                      <tr class="ps-year">
                        <td>Total <?=$m['year'];?></td>
                        <td class="d-none d-lg-table-cell"></td>
                        <td colspan="<?=count($codes);?>"></td>
                        <td class="ps-num"><?=$h($year_totals[$m['year']]);?></td>
                        <td></td>
                      </tr>
                      <?php endif; ?>
                      <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-info">
                      <tr>
                        <th scope="row">Total</th>
                        <th class="d-none d-lg-table-cell"></th>
                        <?php foreach($codes as $c): ?>
                        <th class="ps-num"><?=$h($wp_totals[$c] ?? 0);?></th>
                        <?php endforeach; ?>
                        <th class="ps-num"><?=$h($total_hours);?></th>
                        <th></th>
                      </tr>
                    </tfoot>
                  </table>
                </div>
              </div>

              <!-- Work package summary -->
              <div class="card mb-4">
                <div class="card-header">
                  <h5 class="mb-0">Summary by Work Package</h5>
                </div>
                <div class="card-body">
                  <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                      <thead class="table-light">
                        <tr><th>Work Package</th><th class="text-end">Hours</th><th class="text-end">Share</th></tr>
                      </thead>
                      <tbody>
                        <?php foreach($codes as $c): $v = (float)($wp_totals[$c] ?? 0); ?>
                        <tr<?=$v > 0 ? '' : ' class="text-muted"';?>>
                          <td><?=$e($c . ' - ' . $wp_names[$c]);?></td>
                          <td class="text-end"><?=$h($v);?></td>
                          <td class="text-end"><?=$total_hours > 0 ? round($v / $total_hours * 100) : 0;?>%</td>
                        </tr>
                        <?php endforeach; ?>
                      </tbody>
                      <tfoot class="table-info">
                        <tr><th>Total</th><th class="text-end"><?=$h($total_hours);?> hours</th><th class="text-end">100%</th></tr>
                      </tfoot>
                    </table>
                  </div>
                </div>
              </div>

              <!-- Every daily entry, month by month -->
              <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                  <h5 class="mb-0">Daily Time Entries</h5>
                  <div class="btn-group btn-group-sm" role="group" aria-label="Show or hide the months">
                    <button type="button" class="btn btn-outline-secondary" id="psExpand"><i class="ti ti-chevrons-down me-1"></i>Expand all</button>
                    <button type="button" class="btn btn-outline-secondary" id="psCollapse"><i class="ti ti-chevrons-up me-1"></i>Collapse all</button>
                  </div>
                </div>
                <div class="card-body">
                  <?php foreach($months as $m): $n = count($m['entries']); ?>
                  <details class="ps-month"<?=count($months) === 1 ? ' open' : '';?>>
                    <summary>
                      <strong><?=$e($m['label']);?></strong>
                      <span class="ps-meta"><?=$h($m['hours']);?> h · <?=$n === 1 ? '1 entry' : $n . ' entries';?><?php
                        if($m['approved_by'] !== '' || !empty($m['approved_at'])): ?> · approved<?=$m['approved_by'] !== '' ? ' by ' . $e($m['approved_by']) : '';?><?=!empty($m['approved_at']) ? ' on ' . $e(date('M d, Y', strtotime($m['approved_at']))) : '';?><?php endif; ?></span>
                    </summary>
                    <div class="ps-body">
                      <?php if($m['comments'] !== ''): ?>
                      <div class="alert alert-info py-2 mb-2"><strong><i class="ti ti-message-circle me-1"></i>Comments:</strong> <?=nl2br($e($m['comments']));?></div>
                      <?php endif; ?>
                      <div class="table-responsive">
                        <table class="table table-sm table-bordered table-striped">
                          <thead class="table-light">
                            <tr><th style="width:9rem">Date</th><th class="text-end" style="width:6rem">Hours</th><th style="width:12rem">Work Package</th><th>Comments</th></tr>
                          </thead>
                          <tbody>
                            <?php foreach($m['entries'] as $d): $code = strtoupper(trim((string)$d['work_package'])); ?>
                            <tr>
                              <td class="text-nowrap"><?=$e(date('D, M d, Y', strtotime($d['date'])));?></td>
                              <td class="text-end"><?=$h($d['hours']);?></td>
                              <td><?=$e($code !== '' ? $code . (isset($wp_names[$code]) && $wp_names[$code] !== $code ? ' - ' . $wp_names[$code] : '') : 'No work package');?></td>
                              <td><?=nl2br($e($d['activity_description']));?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(!$n): ?>
                            <tr><td colspan="4" class="text-center text-muted">No daily entries recorded.</td></tr>
                            <?php endif; ?>
                          </tbody>
                        </table>
                      </div>
                      <a href="<?=base_url('viewTimesheet/' . $m['timesheet_id']);?>" class="btn btn-sm btn-outline-info"><i class="ti ti-eye me-1"></i>Open <?=$e($m['label']);?></a>
                    </div>
                  </details>
                  <?php endforeach; ?>
                </div>
              </div>
              <?php endif; ?>
            </div>
            <!--/ Content -->

            <!-- Footer -->
            <footer class="content-footer footer bg-footer-theme">
              <div class="container-xxl">
                <div class="footer-container d-flex align-items-center justify-content-between py-2 flex-md-row flex-column">
                  <div>
                    ©
                    <script>
                      document.write(new Date().getFullYear());
                    </script>
                    , made with ❤️ by <a href="#" target="_blank" class="fw-semibold">ERASMUS+ GREATER</a>
                  </div>
                </div>
              </div>
            </footer>
            <!-- / Footer -->

            <div class="content-backdrop fade"></div>
          </div>
          <!--/ Content wrapper -->
        </div>

        <!--/ Layout container -->
      </div>
    </div>

    <!-- Overlay -->
    <div class="layout-overlay layout-menu-toggle"></div>

    <!-- Drag Target Area To SlideIn Menu On Small Screens -->
    <div class="drag-target"></div>

    <!--/ Layout wrapper -->

    <!-- Core JS -->
    <script src="<?=asset_url('vendor/libs/jquery/jquery.js');?>"></script>
    <script src="<?=asset_url('vendor/libs/popper/popper.js');?>"></script>
    <script src="<?=asset_url('vendor/js/bootstrap.js');?>"></script>
    <script src="<?=asset_url('vendor/libs/perfect-scrollbar/perfect-scrollbar.js');?>"></script>
    <script src="<?=asset_url('vendor/libs/node-waves/node-waves.js');?>"></script>
    <script src="<?=asset_url('vendor/libs/hammer/hammer.js');?>"></script>
    <script src="<?=asset_url('vendor/libs/i18n/i18n.js');?>"></script>
    <script src="<?=asset_url('vendor/libs/typeahead-js/typeahead.js');?>"></script>
    <script src="<?=asset_url('vendor/js/menu.js');?>"></script>

    <!-- Main JS -->
    <script src="<?=base_url();?>assets/js/main.js?v=<?=filemtime(FCPATH.'assets/js/main.js');?>"></script>


    <!-- Page JS -->
    <script>
    (function () {
      // Switch to another person, keeping "All time" if chosen
      var sel = document.getElementById('psPerson');
      if (sel) {
        sel.addEventListener('change', function () {
          window.location.href = sel.dataset.base + sel.value + (sel.dataset.all === '1' ? '?year=all' : '');
        });
      }
      var months = document.querySelectorAll('.ps-month');
      var expand = document.getElementById('psExpand');
      var collapse = document.getElementById('psCollapse');
      if (expand) expand.addEventListener('click', function () { months.forEach(function (d) { d.open = true; }); });
      if (collapse) collapse.addEventListener('click', function () { months.forEach(function (d) { d.open = false; }); });
    })();
    </script>
  </body>
</html>
