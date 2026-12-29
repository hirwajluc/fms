<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Fms extends CI_Controller {

	/**
	 * Index Page for this controller.
	 */
	protected $data = array();

	public function __construct(){
		parent::__construct();
		// Use Auth Manager for authentication
		$this->auth_manager->require_login();

		// Deliverable Viewers may open only the deliverables shared with them (Deliverables
		// controller). Every page of this controller is closed to them, except setting their
		// own password and logging out.
		if($this->auth_manager->is_deliverable_viewer()){
			$method = $this->router->fetch_method();
			if($method === 'index'){
				redirect('deliverables');
			}
			if(!in_array($method, array('changePassword', 'processChangePassword', 'logout'), TRUE)){
				show_error('Access Denied: your account can only open the deliverables shared with you.', 403, 'Access Denied');
			}
		}
	}

	/**
	 * Deliverable Viewer accounts are created and managed on a deliverable's Access panel
	 * (Super Admins only); the user form cannot edit them, because their role is not one of its roles.
	 */
	private function refuse_deliverable_viewer_edit($person){
		if(($person['role_name'] ?? '') !== Auth_manager::ROLE_DELIVERABLE_VIEWER){
			return;
		}
		if(!$this->auth_manager->is_super_admin()){
			show_error('Access Denied: You cannot edit this user.', 403);
		}
		$this->session->set_flashdata('error', 'Deliverable Viewer accounts are managed on the deliverable page, under Access.');
		redirect('deliverables');
	}

	public function index(){
		$this->data['title'] = 'FMS - Dashboard';

		$user = $this->auth_manager->get_current_user();
		$this->data['user'] = $user;
		$this->data['role'] = $user['role'];

		// Human-readable role label (no underscores)
		$raw_role = $this->session->userdata('fms_role_name') ?: $user['role'];
		$this->data['role_label'] = ucwords(str_replace('_', ' ', $raw_role));

		if($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin()){
			// The whole project
			$this->load->helper('dashboard');
			$this->data['dash'] = $this->dashboard_overview(NULL, NULL);

		} elseif($this->auth_manager->is_coordinator()){
			// The coordinator's institution only; Other Files as the coordinator's listing shows them
			$this->load->helper('dashboard');
			$this->data['dash'] = $this->dashboard_overview(
				(int)$this->session->userdata('fms_partner_id') ?: -1,   // no partner: show nothing, never everything
				(int)$this->session->userdata('fms_user_id')
			);

		} else {
			$user_id = $this->session->userdata('fms_user_id');
			$this->data['total_timesheets']   = count($this->fmsm_enhanced->get_all_timesheets($user_id));
			$this->data['pending_timesheets'] = count($this->fmsm_enhanced->get_all_timesheets($user_id, NULL, 'submitted'));
			$this->data['approved_timesheets']= count($this->fmsm_enhanced->get_all_timesheets($user_id, NULL, 'approved'));
			$this->data['chart_timesheet_status'] = $this->fmsm_enhanced->get_timesheets_by_status(NULL, $user_id);
		}

		$this->load->view('pages/dashboard', $this->data);
	}

	// ==================== DASHBOARD OVERVIEW ====================
	// Super Admins and Admins see every partner ($partner_id NULL); a coordinator sees
	// one partner, and their own Other Files uploads ($uploaded_by), as the lists do.

	private function dashboard_overview($partner_id, $uploaded_by){
		$m       = $this->fmsm_enhanced;
		$all     = $partner_id === NULL;
		$period  = $this->dashboard_period($m->dashboard_data_span($partner_id));
		$wps     = $m->dashboard_work_packages();
		$months  = $period['months'];

		// ── Hours (submitted and approved timesheets) ──
		$by_month = array('approved' => array(), 'submitted' => array());
		$by_wp = $by_who = $cells = array();
		$hours_total = $hours_approved = 0;
		foreach($m->dashboard_hours_rows($period['from_ym'], $period['to_ym'], $partner_id) as $r){
			$h   = (float)$r['hours'];
			$ym  = (int)$r['ym'];
			$who = $all ? (int)$r['partner_id'] : (int)$r['user_id'];
			$wp  = trim((string)$r['wp']);
			$by_month[$r['status']][$ym] = ($by_month[$r['status']][$ym] ?? 0) + $h;
			$by_wp[$wp]   = ($by_wp[$wp] ?? 0) + $h;
			$by_who[$who] = ($by_who[$who] ?? 0) + $h;
			if(!isset($cells[$who][$ym])) $cells[$who][$ym] = array('hours' => 0, 'sheets' => array());
			$cells[$who][$ym]['hours'] += $h;
			$cells[$who][$ym]['sheets'][(int)$r['timesheet_id']] = $r['status'];
			$hours_total += $h;
			if($r['status'] === 'approved') $hours_approved += $h;
		}
		foreach($cells as $who => $row){
			foreach($row as $ym => $c){
				$cells[$who][$ym] = array(
					'hours'   => $c['hours'],
					'sheets'  => count($c['sheets']),
					'waiting' => count(array_keys($c['sheets'], 'submitted', TRUE)),
				);
			}
		}

		// Work packages in order (every one listed), then any other code found in the data
		$hours_wp = array();
		$wp_names = array();
		foreach($wps as $w){
			$wp_names[strtoupper($w['code'])] = $w['name'];
			$hours_wp[] = array('label' => $w['code'], 'title' => $w['name'], 'value' => $by_wp[strtoupper($w['code'])] ?? 0);
		}
		foreach($by_wp as $code => $h){
			if(!isset($wp_names[$code])) $hours_wp[] = array('label' => $code !== '' ? $code : 'No work package', 'value' => $h);
		}

		// Rows of the "who" charts: partners (whole project) or people (one partner)
		$who_rows = array();
		if($all){
			$known = array();
			foreach($m->get_all_partners(NULL) as $p){
				$known[(int)$p['partner_id']] = $p;
			}
			foreach($known as $pid => $p){
				if($p['status'] !== 'active' && !isset($by_who[$pid])) continue;
				$who_rows[$pid] = array('label' => $p['short_name'] ?: $p['name'], 'title' => $p['name']);
			}
			foreach($by_who as $pid => $h){
				if(!isset($who_rows[$pid])) $who_rows[$pid] = array('label' => 'Partner ' . $pid, 'title' => '');
			}
		} else {
			foreach($m->dashboard_people($partner_id, array_keys($by_who)) as $p){
				$who_rows[(int)$p['user_id']] = array('label' => trim($p['first_name'] . ' ' . $p['last_name']), 'title' => '');
			}
			foreach($by_who as $uid => $h){
				if(!isset($who_rows[$uid])) $who_rows[$uid] = array('label' => 'User ' . $uid, 'title' => '');
			}
		}
		uasort($who_rows, function($a, $b){ return strcasecmp($a['label'], $b['label']); });

		$hours_who = $heat = array();
		foreach($who_rows as $id => $w){
			$hours_who[] = array('label' => $w['label'], 'title' => $w['title'], 'value' => $by_who[$id] ?? 0);
			$heat[]      = array('label' => $w['label'], 'title' => $w['title'], 'cells' => $cells[$id] ?? array());
		}
		usort($hours_who, function($a, $b){
			return $b['value'] <=> $a['value'] ?: strcasecmp($a['label'], $b['label']);
		});

		// Listed with no hours in this period but with hours in other months: named under the chart
		$hours_outside = array();
		if($period['key'] !== 'all'){
			foreach($m->dashboard_hours_all_time_by_who($partner_id, $all) as $id => $h){
				if($h > 0 && empty($by_who[$id]) && isset($who_rows[$id])) $hours_outside[] = $who_rows[$id]['label'];
			}
			sort($hours_outside, SORT_NATURAL | SORT_FLAG_CASE);
		}

		// ── Spending (pending and approved expenses, in euro) ──
		$spend = $this->dashboard_spending($m->dashboard_expense_rows($period['from_date'], $period['to_date'], $partner_id));
		$spend_wp = array();
		foreach($wps as $w){
			$spend_wp[] = array('label' => $w['code'], 'title' => $w['name'], 'value' => $spend['by_wp'][strtoupper($w['code'])] ?? 0);
		}
		foreach($spend['by_wp'] as $code => $v){
			if(!isset($wp_names[$code])) $spend_wp[] = array('label' => $code !== '' ? $code : 'No work package', 'value' => $v);
		}
		$spend_cat = array();
		foreach($spend['by_category'] as $cat => $v){
			$spend_cat[] = array('label' => $cat, 'value' => $v);
		}
		usort($spend_cat, function($a, $b){ return $b['value'] <=> $a['value']; });
		$spend_partner = array();
		if($all){
			foreach($who_rows as $pid => $w){
				$spend_partner[] = array('label' => $w['label'], 'title' => $w['title'], 'value' => $spend['by_partner'][$pid] ?? 0);
			}
			usort($spend_partner, function($a, $b){
				return $b['value'] <=> $a['value'] ?: strcasecmp($a['label'], $b['label']);
			});
		}

		// ── Files uploaded in the period ──
		$files_wp = array();
		$files_total = 0;
		foreach($m->dashboard_files_by_wp($period['from_date'], $period['to_date'], $partner_id, $uploaded_by) as $f){
			$files_wp[] = array('label' => $f['code'], 'title' => $f['name'], 'value' => (int)$f['cnt']);
			$files_total += (int)$f['cnt'];
		}

		// ── Shares of one whole (donuts) ──
		// Staff categories as on the timesheet form; anything else counts as Other
		$categories = array('Senior Lecturer / Professor' => 0, 'Junior Lecturer / Research assistant' => 0,
			'Technician' => 0, 'Administrative' => 0, 'Other' => 0);
		$category_keys = array();
		foreach(array_keys($categories) as $c) $category_keys[strtolower($c)] = $c;
		foreach($m->dashboard_hours_by_category($period['from_ym'], $period['to_ym'], $partner_id) as $r){
			$c = $category_keys[strtolower($r['category'])] ?? 'Other';
			$categories[$c] += (float)$r['hours'];
		}
		// File families by extension; anything else counts as Other
		$families = array('Word' => 0, 'Excel' => 0, 'PDF' => 0, 'PowerPoint' => 0, 'Other' => 0);
		$family_of = array('doc' => 'Word', 'docx' => 'Word', 'odt' => 'Word', 'rtf' => 'Word',
			'xls' => 'Excel', 'xlsx' => 'Excel', 'xlsm' => 'Excel', 'csv' => 'Excel', 'ods' => 'Excel',
			'pdf' => 'PDF', 'ppt' => 'PowerPoint', 'pptx' => 'PowerPoint', 'odp' => 'PowerPoint');
		foreach($m->dashboard_files_by_ext($period['from_date'], $period['to_date'], $partner_id, $uploaded_by) as $r){
			$families[$family_of[$r['ext']] ?? 'Other'] += (int)$r['cnt'];
		}
		$rejected = $this->dashboard_spending($m->dashboard_expense_rows($period['from_date'], $period['to_date'], $partner_id, array('rejected')));
		$shares = array(
			'hours_status'   => $m->dashboard_hours_by_status($period['from_ym'], $period['to_ym'], $partner_id),
			'spend_rejected' => $rejected['total'],
			'rejected_unconverted' => $rejected['unconverted'],
			'hours_category' => $categories,
			'files_type'     => $families,
		);

		$dash = array(
			'all'             => $all,
			'period'          => $period,
			'shares'          => $shares,
			'counts'          => $m->dashboard_counts($partner_id, $uploaded_by),
			'hours_series'    => array(
				array('name' => 'Approved',          'color' => '#008a17', 'values' => $by_month['approved']),
				array('name' => 'Awaiting approval', 'color' => '#f2a600', 'values' => $by_month['submitted']),
			),
			'hours_total'     => $hours_total,
			'hours_approved'  => $hours_approved,
			'hours_wp'        => $hours_wp,
			'hours_who'       => $hours_who,
			'hours_outside'   => $hours_outside,
			'heat'            => $heat,
			'ts_status'       => $m->dashboard_timesheet_status($period['from_ym'], $period['to_ym'], $partner_id),
			'ex_status'       => $m->dashboard_expense_status($period['from_date'], $period['to_date'], $partner_id),
			'spend'           => $spend,
			'spend_wp'        => $spend_wp,
			'spend_cat'       => $spend_cat,
			'spend_partner'   => $spend_partner,
			'files_wp'        => $files_wp,
			'files_total'     => $files_total,
		);

		if($all){
			// What waits for approval, per partner
			$names = array();
			foreach($m->get_all_partners(NULL) as $p) $names[(int)$p['partner_id']] = $p;
			$waiting = array();
			foreach($m->dashboard_waiting_by_partner() as $pid => $w){
				$p = $names[$pid] ?? NULL;
				$waiting[] = $w + array(
					'label' => $p ? ($p['short_name'] ?: $p['name']) : ($pid ? 'Partner ' . $pid : 'No partner'),
					'title' => $p ? $p['name'] : '',
				);
			}
			usort($waiting, function($a, $b){ return strcasecmp($a['label'], $b['label']); });
			$dash['waiting'] = $waiting;

			$signins = $m->dashboard_signins($period['from_date'], $period['to_date']);
			$logins  = array();
			foreach($signins['months'] as $ym => $s) $logins[$ym] = $s['logins'];
			$dash['signins'] = array(
				'series' => array(array('name' => 'Sign-ins', 'color' => '#257de0', 'values' => $logins)),
				'total'  => array_sum($logins),
				'people' => $signins['people'],
			);
			// Deliverables are managed by Super Admins only
			$dash['deliverables'] = $this->auth_manager->is_super_admin() ? $m->dashboard_deliverables() : array();
		} else {
			$dash['waiting_timesheets'] = $m->dashboard_waiting_timesheets($partner_id);
		}
		return $dash;
	}

	/**
	 * Expense rows to euro totals by partner, work package and category. EUR counts as
	 * is and RWF at its rate (as on the Expenses page); other currencies, and RWF
	 * without a rate, are counted apart because they have no euro value.
	 */
	private function dashboard_spending($rows){
		$out = array('total' => 0, 'approved' => 0, 'pending' => 0, 'count' => 0,
			'by_partner' => array(), 'by_wp' => array(), 'by_category' => array(), 'unconverted' => array());
		foreach($rows as $r){
			$cur    = strtoupper(trim((string)$r['Currency']));
			$amount = (float)$r['Amount'];
			$rate   = (float)($r['forex_rate'] ?? 0);
			if($cur === 'EUR' || $cur === 'EURO'){
				$eur = $amount;
			} elseif($cur === 'RWF' && $rate > 0){
				$eur = $amount / $rate;
			} else {
				$key = $cur !== '' ? $cur : '?';
				if(!isset($out['unconverted'][$key])) $out['unconverted'][$key] = array('count' => 0, 'amount' => 0);
				$out['unconverted'][$key]['count']++;
				$out['unconverted'][$key]['amount'] += $amount;
				continue;
			}
			$wp  = strtoupper(trim((string)$r['WorkPackage']));
			$cat = trim((string)$r['Category']);
			$cat = $cat !== '' ? $cat : 'Uncategorised';
			$pid = (int)$r['partner_id'];
			$out['total'] += $eur;
			$out['count']++;
			$out[$r['status'] === 'approved' ? 'approved' : 'pending'] += $eur;
			$out['by_partner'][$pid]  = ($out['by_partner'][$pid] ?? 0) + $eur;
			$out['by_wp'][$wp]        = ($out['by_wp'][$wp] ?? 0) + $eur;
			$out['by_category'][$cat] = ($out['by_category'][$cat] ?? 0) + $eur;
		}
		return $out;
	}

	/**
	 * The dashboard period, from ?period=: the last 12 months (default), one calendar
	 * year, or the whole project (first month with data to now).
	 */
	private function dashboard_period($span){
		$now   = (int)date('Ym');
		$first = $span['lo'] ? intdiv($span['lo'], 100) : (int)date('Y');
		$last  = max((int)date('Y'), $span['hi'] ? intdiv($span['hi'], 100) : 0);

		// Staff often record months long past, so the whole project comes first and is the default
		$options = array('all' => 'Whole project', '12m' => 'Last 12 months');
		for($y = $last; $y >= $first; $y--) $options['y' . $y] = (string)$y;

		$key = $this->input->get('period');
		$key = is_string($key) && isset($options[$key]) ? $key : 'all';

		if($key === 'all'){
			$from = $span['lo'] ?: $this->ym_add($now, -11);
			$to   = max($now, $span['hi'] ?: $now);
		} elseif($key[0] === 'y'){
			$y    = (int)substr($key, 1);
			$from = $y * 100 + 1;
			$to   = $y * 100 + 12;
		} else {
			$from = $this->ym_add($now, -11);
			$to   = $now;
		}
		if($from > $to) $from = $to;
		// At most ten years, the most recent ones
		if((intdiv($to, 100) * 12 + $to % 100) - (intdiv($from, 100) * 12 + $from % 100) >= 120){
			$from = $this->ym_add($to, -119);
		}

		$months = array();
		for($ym = $from; $ym <= $to; $ym = $this->ym_add($ym, 1)){
			$months[] = array('ym' => $ym);
		}

		$to_y = intdiv($to, 100);
		$to_m = $to % 100;
		return array(
			'key'       => $key,
			'options'   => $options,
			'from_ym'   => $from,
			'to_ym'     => $to,
			'from_date' => sprintf('%04d-%02d-01', intdiv($from, 100), $from % 100),
			'to_date'   => date('Y-m-t', mktime(0, 0, 0, $to_m, 1, $to_y)),
			'label'     => date('M Y', mktime(0, 0, 0, $from % 100, 1, intdiv($from, 100))) . ' – ' . date('M Y', mktime(0, 0, 0, $to_m, 1, $to_y)),
			'months'    => $months,
		);
	}

	/** YYYYMM plus $n months. */
	private function ym_add($ym, $n){
		$i = intdiv($ym, 100) * 12 + ($ym % 100 - 1) + $n;
		return intdiv($i, 12) * 100 + ($i % 12) + 1;
	}

	// ==================== END DASHBOARD OVERVIEW ====================

	public function expenses(){
		// Only coordinators and admins can view expenses
		if(!$this->auth_manager->can_upload_expenses() && !$this->auth_manager->is_admin()){
			show_error('Access Denied: You do not have permission to view expenses.', 403);
		}

		$this->data["title"] = "FMS - Expenses";

		// Get expenses based on role
		if($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin()){
			$this->data['expenses'] = $this->fmsm_enhanced->get_all_expenses();
		} else {
			$partner_id = $this->session->userdata('fms_partner_id');
			$this->data['expenses'] = $this->fmsm_enhanced->get_all_expenses($partner_id);
		}

		$this->data['all_partners'] = $this->fmsm_enhanced->get_all_partners();
		$this->load->view('pages/expenses', $this->data);
	}

	public function timesheets(){
		$this->data["title"] = "FMS - TimeSheets";

		// Get timesheets based on role
		if($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin()){
			$this->data['timesheets'] = $this->fmsm_enhanced->get_all_timesheets();
		} else if($this->auth_manager->is_coordinator()){
			// A coordinator without a partner sees nothing (an empty partner would mean every partner)
			$partner_id = (int)$this->session->userdata('fms_partner_id') ?: -1;
			$this->data['timesheets'] = $this->fmsm_enhanced->get_all_timesheets(NULL, $partner_id);
		} else {
			$user_id = $this->session->userdata('fms_user_id');
			$this->data['timesheets'] = $this->fmsm_enhanced->get_all_timesheets($user_id);
		}

		// Edit and Delete show on timesheets this user may still change
		foreach($this->data['timesheets'] as &$row){
			$row['can_change'] = $this->can_change_timesheet($row);
		}
		unset($row);

		$this->data['approval_groups'] = $this->timesheet_approval_groups($this->data['timesheets']);
		$this->data['all_partners'] = $this->fmsm_enhanced->get_all_partners();
		$this->load->view('pages/timesheets', $this->data);
	}

	public function newTimesheet(){
		$this->data["title"] = "FMS - New Timesheet";

		$user_id = $this->session->userdata('fms_user_id');
		$user    = $this->fmsm_enhanced->get_user_by_id($user_id);

		if($user){
			$this->data['user']         = $user;
			$this->data['partner_id']   = $user['partner_id'];
			$this->data['partner_name'] = $user['partner_name'];
		}

		// Coordinators can create timesheets on behalf of their staff
		$user_ids = array((int)$user_id);
		if($this->auth_manager->is_coordinator()){
			$partner_id = $this->session->userdata('fms_partner_id');
			$this->data['staff_users'] = $this->fmsm_enhanced->get_all_users($partner_id);
			foreach($this->data['staff_users'] as $su){
				$user_ids[] = (int)$su['user_id'];
			}
		}

		// Months that already have a timesheet, per person, with the entries already recorded
		// in them, so the form can show what is new before submitting
		$rows = $this->fmsm_enhanced->get_timesheet_months($user_ids);
		$keys = array();
		foreach($this->fmsm_enhanced->get_timesheet_entry_rows(array_column($rows, 'timesheet_id')) as $d){
			$keys[(int)$d['timesheet_id']][] = $this->timesheet_entry_key($d['date'], $d['work_package'], $d['hours']);
		}
		$taken = array();
		foreach($rows as $row){
			$taken[(int)$row['user_id']][sprintf('%04d-%02d', $row['year'], $row['month'])] = array(
				'id'      => (int)$row['timesheet_id'],
				'status'  => $row['status'],
				'entries' => $keys[(int)$row['timesheet_id']] ?? array(),
			);
		}
		$this->data['taken_months'] = $taken;
		$this->data['own_user_id']  = (int)$user_id;

		$this->load->view('pages/newtimesheet', $this->data);
	}

	/**
	 * A spreadsheet cell as plain data: text (rich text and inline strings included) or a number.
	 * Formulas give their result. PhpSpreadsheet returns rich text as an object, which would
	 * otherwise reach the browser as "[object Object]".
	 */
	private function excel_cell($worksheet, $coord){
		$cell = $worksheet->getCell($coord);
		try {
			$value = $cell->getCalculatedValue();
		} catch(\Throwable $e) {
			$value = $cell->getOldCalculatedValue();
			if($value === null){
				$value = $cell->getValue();
			}
		}
		if($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText){
			$value = $value->getPlainText();
		}
		if(is_string($value)){
			$value = trim($value);
		} elseif(is_object($value)){
			$value = method_exists($value, '__toString') ? trim((string)$value) : '';
		}
		return $value;
	}

	public function parseTimesheetExcel(){
		// Only accept AJAX requests
		if(!$this->input->is_ajax_request()){
			show_error('Invalid request', 403);
		}

		// Check if file was uploaded
		if(empty($_FILES['excel_file']['name'])){
			echo json_encode(array('success' => false, 'message' => 'No file uploaded'));
			return;
		}

		// Validate file upload
		if($_FILES['excel_file']['error'] !== UPLOAD_ERR_OK){
			log_message('error', 'Excel file upload error: ' . $_FILES['excel_file']['error']);
			echo json_encode(array(
				'success' => false,
				'message' => 'File upload failed. Please try again.',
				'debug' => 'Upload error code: ' . $_FILES['excel_file']['error']
			));
			return;
		}

		// Load PhpSpreadsheet
		require_once FCPATH . 'vendor/autoload.php';

		try {
			$file_path = $_FILES['excel_file']['tmp_name'];

			// Validate file exists
			if(!file_exists($file_path)){
				throw new Exception('Uploaded file not found');
			}

			log_message('info', 'Parsing Excel file: ' . $_FILES['excel_file']['name']);
			$spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file_path);

			// Find the "Timesheet Erasmus+" sheet or any sheet with "timesheet" in the name (not summary)
			$worksheet = null;
			$sheetCount = $spreadsheet->getSheetCount();
			$sheetNames = array();

			log_message('info', 'Excel file has ' . $sheetCount . ' sheets');

			for($i = 0; $i < $sheetCount; $i++){
				$sheet = $spreadsheet->getSheet($i);
				$sheetName = $sheet->getTitle();
				$sheetNames[] = $sheetName;
				$sheetNameLower = strtolower($sheetName);

				log_message('info', 'Sheet ' . $i . ': ' . $sheetName);

				// Look for sheet with "timesheet" in the name but NOT "summary"
				if(strpos($sheetNameLower, 'timesheet') !== false && strpos($sheetNameLower, 'summary') === false){
					$worksheet = $sheet;
					log_message('info', 'Found timesheet sheet: ' . $sheetName);
					break;
				}
			}

			// If not found, try to use a specific sheet name
			if(!$worksheet){
				log_message('info', 'No sheet with "timesheet" found, trying fallback methods');
				try {
					$worksheet = $spreadsheet->getSheetByName('Timesheet Erasmus+');
					log_message('info', 'Using sheet: Timesheet Erasmus+');
				} catch(Exception $e) {
					// If still not found, use the third sheet (index 2) as fallback
					if($sheetCount > 2){
						$worksheet = $spreadsheet->getSheet(2);
						log_message('info', 'Using sheet index 2: ' . $worksheet->getTitle());
					} else {
						$worksheet = $spreadsheet->getSheet(0);
						log_message('info', 'Using sheet index 0: ' . $worksheet->getTitle());
					}
				}
			}

			$entries = array();
			$staff_info = array();

			log_message('info', 'Using worksheet: ' . $worksheet->getTitle());

			// Staff details and the table header are found by their labels in column A,
			// so a sheet whose rows are shifted (an extra title row, logos above) still works.
			// Template: A7 Employee / A8 Organization / A9 Staff category (values in C), header in row 12.
			$header_row = 0;
			try {
				for($r = 1; $r <= 30; $r++){
					$label = strtolower((string)$this->excel_cell($worksheet, 'A' . $r));
					$value = $this->excel_cell($worksheet, 'C' . $r);
					if($label === 'employee' || $label === 'name'){
						$staff_info['name'] = $value;
					} elseif(strpos($label, 'organi') === 0){
						$staff_info['organization'] = $value;
					} elseif(strpos($label, 'staff category') === 0 || strpos($label, 'category of staff') === 0){
						$staff_info['staff_category'] = $value;
					} elseif(strpos($label, 'hours') !== false
					         && stripos((string)$this->excel_cell($worksheet, 'B' . $r), 'date') === 0){
						$header_row = $r;
						break;
					}
				}
				log_message('info', 'Staff info extracted - Name: ' . ($staff_info['name'] ?? '') . ', Org: ' . ($staff_info['organization'] ?? '') . ', Category: ' . ($staff_info['staff_category'] ?? ''));
			} catch(\Throwable $e) {
				log_message('error', 'Error extracting staff info: ' . $e->getMessage());
				// Continue anyway - staff info is optional
			}

			// Daily entries start right after the header row (row 13 in the template)
			// A=Total hours, B=Date (dd/mm/yyyy), C=Work Package, D=Comments
			$row = $header_row ? $header_row + 1 : 13;
			$max_rows = $row + 200; // Safety limit

			log_message('info', 'Starting to parse daily entries from row ' . $row);

			while($row < $max_rows){
				try {
					// Plain values: rich text and inline strings become text, formulas their result
					$total_hours = $this->excel_cell($worksheet, 'A' . $row);
					$date_cell = $this->excel_cell($worksheet, 'B' . $row);
					$work_package = $this->excel_cell($worksheet, 'C' . $row);
					$comments = $this->excel_cell($worksheet, 'D' . $row);

					// Log raw values for debugging
					$comments_preview = is_string($comments) ? substr($comments, 0, 50) : (string)$comments;
					log_message('info', 'Row ' . $row . ' - Raw values: Hours=' . $total_hours . ', Date=' . $date_cell . ', WP=' . $work_package . ', Comments=' . $comments_preview);

					// Stop if we hit an empty row
					if(empty($total_hours) && empty($date_cell)){
						log_message('info', 'Reached end of entries at row ' . $row);
						break;
					}

					// Skip if no hours or invalid data
					if(empty($total_hours) || $total_hours == 0 || empty($work_package)){
						$row++;
						continue;
					}

					// Parse the date
					$date_formatted = '';
					$date_raw = '';
					if(!empty($date_cell)){
						try {
							if(is_numeric($date_cell)){
								// Excel date serial number - validate it's reasonable (after 1900, before 2100)
								if($date_cell > 0 && $date_cell < 73050){
									$date_obj = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($date_cell);
									$parsed_year = $date_obj->format('Y');
									// Validate the year is reasonable (1900-2099)
									if($parsed_year >= 1900 && $parsed_year <= 2099){
										$date_formatted = $date_obj->format('d/m/Y');
										$date_raw = $date_obj->format('Y-m-d');
									} else {
										log_message('info', 'Row ' . $row . ' - Invalid year parsed: ' . $parsed_year);
										$date_formatted = '';
										$date_raw = '';
									}
								} else {
									log_message('info', 'Row ' . $row . ' - Invalid date serial number: ' . $date_cell);
									$date_formatted = '';
									$date_raw = '';
								}
							} else {
								// Try to parse as string date - handle various formats
								try {
									// Try common date formats
									$date_formats = array('d/m/Y', 'd-m-Y', 'Y-m-d', 'm/d/Y', 'm-d-Y');
									$date_obj = null;

									foreach($date_formats as $format) {
										$parsed = DateTime::createFromFormat($format, $date_cell);
										if($parsed !== false) {
											$date_obj = $parsed;
											break;
										}
									}

									// If no format matched, try generic parsing
									if($date_obj === null) {
										$date_obj = new DateTime($date_cell);
									}

									$parsed_year = $date_obj->format('Y');
									if($parsed_year >= 1900 && $parsed_year <= 2099){
										$date_formatted = $date_obj->format('d/m/Y');
										$date_raw = $date_obj->format('Y-m-d');
									} else {
										log_message('info', 'Row ' . $row . ' - Invalid year in string date: ' . $parsed_year);
										$date_formatted = '';
										$date_raw = '';
									}
								} catch(Exception $e) {
									log_message('info', 'Row ' . $row . ' - String date parsing failed: ' . $e->getMessage());
									$date_formatted = '';
									$date_raw = '';
								}
							}
						} catch(Exception $e) {
							log_message('info', 'Date parsing error at row ' . $row . ': ' . $e->getMessage());
							$date_formatted = '';
							$date_raw = '';
						}
					}

					// Skip if date is empty or invalid
					if(empty($date_formatted) || empty($date_raw)){
						log_message('info', 'Row ' . $row . ' - Skipping due to invalid date');
						$row++;
						continue;
					}

					// Extract work package code (e.g., "WP1" from "WP1 - Management and coordination")
					$wp_code = '';
					if(!empty($work_package)){
						if(preg_match('/^(WP\d+)/', $work_package, $matches)){
							$wp_code = $matches[1];
						} else {
							$wp_code = $work_package;
						}
					}

					$entries[] = array(
						'date' => $date_formatted,
						'date_raw' => $date_raw,
						'hours' => round(floatval($total_hours), 2),
						'work_package' => $work_package,
						'work_package_code' => $wp_code,
						'comments' => $comments ? $comments : ''
					);

				} catch(Exception $e) {
					log_message('error', 'Error parsing row ' . $row . ': ' . $e->getMessage());
				}

				$row++;
			}

			log_message('info', 'Parsed ' . count($entries) . ' entries from Excel file');

			if(empty($entries)){
				log_message('error', 'No valid entries found in Excel file');
				echo json_encode(array(
					'success' => false,
					'message' => 'No days found in the Excel file. On the timesheet sheet of the GREATER template (Download template), fill in at least one row with hours, a date and a work package.',
					'debug' => array(
						'sheet_name' => $worksheet->getTitle(),
						'sheet_count' => $sheetCount,
						'sheet_names' => $sheetNames
					)
				));
				return;
			}

			echo json_encode(array(
				'success' => true,
				'entries' => $entries,
				'staff_info' => $staff_info,
				'message' => 'Successfully parsed ' . count($entries) . ' entries from Excel file'
			));

		} catch(Exception $e) {
			// Log comprehensive error details
			log_message('error', 'Excel parsing exception: ' . $e->getMessage() . ' at line ' . $e->getLine() . ' in ' . $e->getFile());
			log_message('error', 'Stack trace: ' . $e->getTraceAsString());

			echo json_encode(array(
				'success' => false,
				'message' => 'Error reading Excel file: ' . $e->getMessage(),
				'debug' => array(
					'error_line' => $e->getLine(),
					'error_file' => basename($e->getFile()),
					'error_type' => get_class($e)
				)
			));
		}
	}

	/** "October 2025" */
	private function month_label($year, $month){
		return date('F Y', mktime(0, 0, 0, (int)$month, 1, (int)$year));
	}

	/** "A", "A and B", "A, B and C" */
	private function join_labels($labels){
		$last = array_pop($labels);
		return $labels ? implode(', ', $labels) . ' and ' . $last : (string)$last;
	}

	/**
	 * Reads the daily entries posted by the timesheet forms and groups them by month,
	 * because a timesheet covers one month and the month comes from the entry dates.
	 * Rows without hours are skipped, as before.
	 * Returns ['months' => ['2025-10' => ['year', 'month', 'label', 'hours', 'entries'], ...]]
	 * in date order, or ['error' => message].
	 */
	private function timesheet_entries_by_month(){
		$dates = (array)$this->input->post('entry_date');
		$hours = (array)$this->input->post('entry_hours');
		$wps   = (array)$this->input->post('entry_work_package');
		$notes = (array)$this->input->post('entry_description');

		$months = array();
		$n = 0;
		foreach($dates as $i => $raw){
			$n++;
			$h = isset($hours[$i]) && is_numeric($hours[$i]) ? round((float)$hours[$i], 2) : 0;
			if($h <= 0){
				continue;
			}
			$raw  = trim((string)$raw);
			$date = DateTime::createFromFormat('!Y-m-d', $raw);
			if(!$date || $date->format('Y-m-d') !== $raw){
				return array('error' => 'Entry ' . $n . ' needs a valid date.');
			}
			$wp = isset($wps[$i]) ? trim((string)$wps[$i]) : '';
			if($wp === ''){
				return array('error' => 'Entry ' . $n . ' (' . $date->format('d/m/Y') . ') needs a work package.');
			}
			$key = $date->format('Y-m');
			if(!isset($months[$key])){
				$months[$key] = array(
					'year'    => (int)$date->format('Y'),
					'month'   => (int)$date->format('n'),
					'label'   => $date->format('F Y'),
					'hours'   => 0,
					'entries' => array(),
				);
			}
			$months[$key]['hours'] = round($months[$key]['hours'] + $h, 2);
			$months[$key]['entries'][] = array(
				'date'                 => $raw,
				'hours'                => $h,
				'work_package'         => $wp,
				'activity_description' => isset($notes[$i]) ? trim((string)$notes[$i]) : '',
			);
		}
		ksort($months);
		foreach($months as &$m){
			usort($m['entries'], function($a, $b){ return strcmp($a['date'], $b['date']); });
		}
		unset($m);
		return array('months' => $months);
	}

	/** The months a user already has timesheets for: ['2025-10' => ['id' => 12, 'status' => 'approved'], ...] */
	private function taken_timesheet_months($user_id, $except_timesheet_id = 0){
		$taken = array();
		foreach($this->fmsm_enhanced->get_timesheet_months(array((int)$user_id)) as $row){
			if((int)$row['timesheet_id'] === (int)$except_timesheet_id){
				continue;
			}
			$taken[sprintf('%04d-%02d', $row['year'], $row['month'])] = array(
				'id'     => (int)$row['timesheet_id'],
				'status' => $row['status'],
			);
		}
		return $taken;
	}

	public function saveTimesheet(){
		// Validate inputs (the month comes from the entry dates)
		$this->form_validation->set_rules('staff_category', 'Staff Category', 'required');

		if($this->form_validation->run() == FALSE){
			$this->session->set_flashdata('error', validation_errors());
			redirect('newTimesheet');
			return;
		}

		$user_id = $this->session->userdata('fms_user_id');
		$user    = $this->fmsm_enhanced->get_user_by_id($user_id);

		// Coordinator creating on behalf of a staff member
		$for_user_id = (int)$this->input->post('for_user_id');
		if($for_user_id && $for_user_id !== $user_id && $this->auth_manager->is_coordinator()){
			$target = $this->fmsm_enhanced->get_user_by_id($for_user_id);
			if($target && $target['partner_id'] == $user['partner_id']){
				$user_id = $for_user_id;
				$user    = $target;
			} else {
				$this->session->set_flashdata('error', 'You can only create timesheets for staff within your own organisation.');
				redirect('newTimesheet');
				return;
			}
		}

		// Daily entries, grouped by month: one timesheet per month
		$grouped = $this->timesheet_entries_by_month();
		if(isset($grouped['error'])){
			$this->session->set_flashdata('error', htmlspecialchars($grouped['error']));
			redirect('newTimesheet');
			return;
		}
		$months = $grouped['months'];
		if(!$months){
			$this->session->set_flashdata('error', 'Please add at least one daily entry with hours.');
			redirect('newTimesheet');
			return;
		}

		// A month that already has a timesheet is never submitted twice. Entries it
		// already has (same date, work package and hours) are skipped; the new ones
		// are added to it and it is resubmitted. "Replace" overwrites it with these
		// entries instead. An approved timesheet is never changed.
		$existing       = $this->taken_timesheet_months($user_id);
		$replace_ticked = $this->input->post('replace_existing') === '1';
		$plan           = array();
		$recorded       = 0;
		$not_added      = array();
		foreach($months as $key => $m){
			if(!isset($existing[$key])){
				$plan[$key] = array('action' => 'create');
				continue;
			}
			$old = $this->fmsm_enhanced->get_timesheet_by_id($existing[$key]['id']);
			if(!$old || !$this->can_view_timesheet($old)){
				$this->session->set_flashdata('error', 'You cannot change the timesheet for ' . $m['label'] . '. Nothing was saved.');
				redirect('newTimesheet');
				return;
			}
			$details = $this->fmsm_enhanced->get_timesheet_details($old['timesheet_id']);
			$changeable = $this->can_change_timesheet($old);
			if($changeable && $replace_ticked){
				$plan[$key] = array('action' => 'replace', 'timesheet' => $old);
				continue;
			}
			$split = $this->split_recorded_entries($m['entries'], $details);
			$recorded += count($split['recorded']);
			if(!$split['new']){
				continue;
			}
			if(!$changeable){
				$not_added[$m['label']] = count($split['new']);
				continue;
			}
			$plan[$key] = array('action' => 'add', 'timesheet' => $old, 'details' => $details, 'new' => $split['new']);
		}

		$approved_note = '';
		foreach($not_added as $label => $n){
			$approved_note .= ' ' . $n . ($n === 1 ? ' entry' : ' entries') . ' for ' . $label . ' could not be added because that timesheet is already approved.';
		}
		if(!$plan){
			$this->session->set_flashdata('error', ($recorded ? $recorded . ($recorded === 1 ? ' entry is' : ' entries are') . ' already recorded. ' : '')
				. 'There is nothing new to add.' . $approved_note . ' Nothing was saved.');
			redirect('newTimesheet');
			return;
		}

		// Signed with the staff member's signature from Settings, if they have one
		$signature = $this->user_signature_path($user_id);
		$now = date('Y-m-d H:i:s');
		$touched = array();
		$failed  = FALSE;

		$this->db->trans_start();
		foreach($plan as $key => $step){
			$m = $months[$key];
			if($step['action'] === 'replace'){
				$this->rewrite_timesheet($step['timesheet'], $m, $this->input->post('staff_category'), $now);
				$touched[] = (int)$step['timesheet']['timesheet_id'];
				continue;
			}
			if($step['action'] === 'add'){
				$this->add_timesheet_entries($step['timesheet'], $step['details'], $step['new'], $now);
				$touched[] = (int)$step['timesheet']['timesheet_id'];
				continue;
			}
			$timesheet_data = array(
				'user_id'        => $user_id,
				'partner_id'     => $user['partner_id'],
				'year'           => $m['year'],
				'month'          => $m['month'],
				'staff_category' => $this->input->post('staff_category'),
				'total_hours'    => $m['hours'],
				'status'         => 'submitted',
				'submitted_at'   => $now
			);
			if($signature){
				$timesheet_data['signature_image'] = $signature;
				$timesheet_data['signature_date']  = $now;
			}
			$timesheet_id = $this->fmsm_enhanced->create_timesheet($timesheet_data);
			if(!$timesheet_id){
				$failed = TRUE;
				break;
			}
			foreach($m['entries'] as $entry){
				$entry['timesheet_id'] = $timesheet_id;
				$this->fmsm_enhanced->save_timesheet_detail($entry);
			}
			$touched[] = $timesheet_id;
		}
		$this->db->trans_complete();

		if($failed || $this->db->trans_status() === FALSE){
			$this->session->set_flashdata('error', 'Failed to save timesheet to database.');
			redirect('newTimesheet');
			return;
		}

		// Notify coordinators and admins: one email for the whole submission
		$rows = array();
		foreach($touched as $id){
			$row = $this->fmsm_enhanced->get_timesheet_by_id($id);
			if($row) $rows[] = $row;
		}
		$submitter_name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
		$admin_emails = $this->fmsm_enhanced->get_admin_emails();
		$coord_emails = $this->fmsm_enhanced->get_coordinator_emails($user['partner_id'] ?? 0);
		$recipients   = array_unique(array_merge($admin_emails, $coord_emails));
		if(count($rows) === 1){
			$this->fms_mailer->timesheet_submitted($rows[0], $submitter_name, $recipients);
		} elseif($rows){
			$this->fms_mailer->timesheets_submitted($rows, $submitter_name, $recipients);
		}

		// Say what happened to each month
		$created = $replaced = $added = array();
		foreach($plan as $key => $step){
			$label = $months[$key]['label'];
			if($step['action'] === 'create'){
				$created[] = $label;
			} elseif($step['action'] === 'replace'){
				$replaced[] = $label;
			} else {
				$n = count($step['new']);
				$added[] = $n . ' new ' . ($n === 1 ? 'entry' : 'entries') . ' to ' . $label;
			}
		}
		$message = array();
		if($created){
			$message[] = count($created) === 1
				? 'Timesheet for ' . $created[0] . ' submitted and pending approval.'
				: (count($created) <= 3
					? 'Timesheets for ' . $this->join_labels($created) . ' submitted and pending approval.'
					: count($created) . ' monthly timesheets submitted (' . $created[0] . ' to ' . end($created) . ') and pending approval.');
		}
		if($added){
			$message[] = 'Added ' . $this->join_labels($added) . ' (resubmitted for approval).';
		}
		if($replaced){
			$message[] = $this->join_labels($replaced) . ' replaced the earlier ' . (count($replaced) === 1 ? 'timesheet' : 'timesheets') . '.';
		}
		if($recorded){
			$message[] = $recorded . ($recorded === 1 ? ' entry was' : ' entries were') . ' already recorded and skipped.';
		}
		$this->session->set_flashdata('success', implode(' ', $message) . $approved_note);
		redirect('timesheets');
	}

	public function approveTimesheet($timesheet_id){
		// Only coordinators and admins can approve timesheets
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: Only coordinators and administrators can approve timesheets.', 403);
		}
		if(!$this->can_approve_timesheet($this->fmsm_enhanced->get_timesheet_by_id($timesheet_id))){
			$this->session->set_flashdata('error', 'This timesheet is not waiting for your approval.');
			redirect('timesheets');
		}

		$approver_id = $this->session->userdata('fms_user_id');
		$comments = $this->input->post('comments');

		// Get approver's signature configuration
		$signature = $this->fmsm_enhanced->get_signature_by_user_id($approver_id);

		if($this->fmsm_enhanced->approve_timesheet($timesheet_id, $approver_id, $comments, $signature)){
			// Notify the staff member
			$ts   = $this->fmsm_enhanced->get_timesheet_by_id($timesheet_id);
			$owner = $ts ? $this->fmsm_enhanced->get_user_by_id($ts['user_id']) : null;
			if($owner && !empty($owner['email'])){
				$name = trim(($owner['first_name'] ?? '') . ' ' . ($owner['last_name'] ?? ''));
				$this->fms_mailer->timesheet_approved($ts, $owner['email'], $name);
			}
			$this->session->set_flashdata('success', 'Timesheet approved successfully.');
		} else {
			$this->session->set_flashdata('error', 'Failed to approve timesheet.');
		}

		redirect('timesheets');
	}

	public function rejectTimesheet($timesheet_id){
		// Only coordinators and admins can reject timesheets
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: Only coordinators and administrators can reject timesheets.', 403);
		}
		if(!$this->can_approve_timesheet($this->fmsm_enhanced->get_timesheet_by_id($timesheet_id))){
			$this->session->set_flashdata('error', 'This timesheet is not waiting for your approval.');
			redirect('timesheets');
		}

		$comments = $this->input->post('comments');

		if(empty($comments)){
			$this->session->set_flashdata('error', 'Comments are required when rejecting a timesheet.');
			redirect('timesheets');
			return;
		}

		if($this->fmsm_enhanced->reject_timesheet($timesheet_id, $comments)){
			// Notify the staff member
			$ts   = $this->fmsm_enhanced->get_timesheet_by_id($timesheet_id);
			$owner = $ts ? $this->fmsm_enhanced->get_user_by_id($ts['user_id']) : null;
			if($owner && !empty($owner['email'])){
				$name = trim(($owner['first_name'] ?? '') . ' ' . ($owner['last_name'] ?? ''));
				$this->fms_mailer->timesheet_rejected($ts, $owner['email'], $name, $comments);
			}
			$this->session->set_flashdata('success', 'Timesheet rejected.');
		} else {
			$this->session->set_flashdata('error', 'Failed to reject timesheet.');
		}

		redirect('timesheets');
	}

	/**
	 * Approve several waiting timesheets of one person at once ("Approve by person" on the
	 * Timesheets page). Each one is approved exactly as with the single Approve button
	 * (approver, date, signature, comments); the person gets one email for all of them.
	 */
	public function approveTimesheets(){
		if(!$this->auth_manager->is_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: Only coordinators and administrators can approve timesheets.', 403);
		}
		if($this->input->method() !== 'post'){
			redirect('timesheets');
		}

		$person_id = (int)$this->input->post('user_id');
		$ids       = array_values(array_unique(array_filter(array_map('intval', (array)$this->input->post('timesheet_ids')))));
		$comments  = trim((string)$this->input->post('comments'));
		if(!$person_id || !$ids){
			$this->session->set_flashdata('error', 'Choose a person and at least one timesheet to approve.');
			redirect('timesheets');
		}

		// Only this person's timesheets that are still waiting for this user's approval
		$approve = array();
		foreach($ids as $id){
			$ts = $this->fmsm_enhanced->get_timesheet_by_id($id);
			if($ts && (int)$ts['user_id'] === $person_id && $this->can_approve_timesheet($ts)){
				$approve[] = $ts;
			}
		}
		$skipped = count($ids) - count($approve);
		if(!$approve){
			$this->session->set_flashdata('error', 'None of the chosen timesheets is waiting for your approval any more. Nothing was changed.');
			redirect('timesheets');
		}
		usort($approve, function($a, $b){
			return ((int)$a['year'] * 100 + (int)$a['month']) - ((int)$b['year'] * 100 + (int)$b['month']);
		});

		$approver_id = (int)$this->session->userdata('fms_user_id');
		$signature   = $this->fmsm_enhanced->get_signature_by_user_id($approver_id);
		$this->db->trans_start();
		foreach($approve as $ts){
			$this->fmsm_enhanced->approve_timesheet($ts['timesheet_id'], $approver_id, $comments === '' ? NULL : $comments, $signature);
		}
		$this->db->trans_complete();
		if(!$this->db->trans_status()){
			$this->session->set_flashdata('error', 'The timesheets could not be approved, so nothing was changed. Please try again.');
			redirect('timesheets');
		}

		$name   = trim($approve[0]['first_name'] . ' ' . $approve[0]['last_name']);
		$labels = array();
		foreach($approve as $ts){
			$label    = date('F Y', mktime(0, 0, 0, (int)$ts['month'], 1, (int)$ts['year']));
			$labels[] = $label;
			$this->fmsm_enhanced->log_activity($approver_id, 'approve', 'timesheet', (int)$ts['timesheet_id'],
				'Approved the ' . $label . ' timesheet of ' . $name . (count($approve) > 1 ? ' (' . count($approve) . ' approved at once)' : ''));
		}

		// One email for all of them
		$owner = $this->fmsm_enhanced->get_user_by_id($person_id);
		if($owner && !empty($owner['email'])){
			$owner_name = trim(($owner['first_name'] ?? '') . ' ' . ($owner['last_name'] ?? ''));
			$this->fms_mailer->timesheets_approved($approve, $owner['email'], $owner_name);
		}

		$n = count($approve);
		$message = 'Approved ' . ($n === 1 ? '1 timesheet' : $n . ' timesheets') . ' of ' . htmlspecialchars($name) . ': ' . $this->join_labels($labels) . '.';
		if($skipped){
			$message .= ' ' . ($skipped === 1 ? '1 chosen timesheet was' : $skipped . ' chosen timesheets were') . ' skipped because '
			          . ($skipped === 1 ? 'it is' : 'they are') . ' no longer waiting for your approval.';
		}
		$this->session->set_flashdata('success', $message);
		redirect('timesheets');
	}

	/**
	 * Who may approve or reject a timesheet: Super Admins and Admins for any partner, a
	 * coordinator only for their own partner, and only while it waits for approval (submitted).
	 */
	private function can_approve_timesheet($timesheet){
		if(!$timesheet || ($timesheet['status'] ?? '') !== 'submitted'){
			return FALSE;
		}
		if($this->auth_manager->is_admin()){
			return TRUE;
		}
		$partner_id = (int)$this->session->userdata('fms_partner_id');
		return $this->auth_manager->is_coordinator() && $partner_id > 0 && (int)$timesheet['partner_id'] === $partner_id;
	}

	/**
	 * The timesheets this user may approve, per person, for "Approve by person":
	 * people by name, each person's months oldest first.
	 */
	private function timesheet_approval_groups($timesheets){
		$groups = array();
		foreach($timesheets as $row){
			if(!$this->can_approve_timesheet($row)){
				continue;
			}
			$uid = (int)$row['user_id'];
			if(!isset($groups[$uid])){
				$groups[$uid] = array(
					'user_id' => $uid,
					'name'    => trim($row['first_name'] . ' ' . $row['last_name']),
					'partner' => (string)($row['partner_name'] ?? ''),
					'hours'   => 0,
					'items'   => array(),
				);
			}
			$groups[$uid]['hours']  += (float)$row['total_hours'];
			$groups[$uid]['items'][] = array(
				'timesheet_id' => (int)$row['timesheet_id'],
				'year'         => (int)$row['year'],
				'month'        => (int)$row['month'],
				'hours'        => (float)$row['total_hours'],
				'category'     => (string)($row['staff_category'] ?? ''),
				'submitted_at' => $row['submitted_at'],
			);
		}
		foreach($groups as &$g){
			usort($g['items'], function($a, $b){
				return ($a['year'] * 100 + $a['month']) - ($b['year'] * 100 + $b['month']);
			});
		}
		unset($g);
		uasort($groups, function($a, $b){
			return strcasecmp($a['name'], $b['name']) ?: strcasecmp($a['partner'], $b['partner']);
		});
		return array_values($groups);
	}

	public function viewTimesheet($timesheet_id){
		// Get the timesheet
		$timesheet = $this->fmsm_enhanced->get_timesheet_by_id($timesheet_id);

		if(!$timesheet){
			show_error('Timesheet not found.', 404);
		}

		// Check access - users can view their own, coordinators can view their institution's, admins can view all
		$user_id = $this->session->userdata('fms_user_id');
		$partner_id = $this->session->userdata('fms_partner_id');

		if(!$this->can_view_timesheet($timesheet)){
			show_error($this->auth_manager->is_coordinator()
				? 'Access Denied: You can only view timesheets from your institution.'
				: 'Access Denied: You can only view your own timesheets.', 403);
		}

		$this->data["title"] = "FMS - View Timesheet";
		$this->data['timesheet'] = $timesheet;
		$this->data['has_staff_signature'] = (bool)$this->timesheet_signature_file($timesheet);
		$this->data['is_own_timesheet']    = (int)$timesheet['user_id'] === (int)$user_id;
		$this->data['can_change']          = $this->can_change_timesheet($timesheet);
		$this->data['timesheet_details'] = $this->fmsm_enhanced->get_timesheet_details($timesheet_id);
		$this->data['work_package_summary'] = $this->fmsm_enhanced->get_timesheet_work_package_summary($timesheet_id);

		$this->load->view('pages/viewtimesheet', $this->data);
	}

	/**
	 * All approved timesheets of one person at once, for one year or the whole project:
	 * hours per month and work package, a work package summary and every daily entry.
	 * ?year=YYYY (default: the latest year with an approved timesheet) or ?year=all.
	 */
	public function personTimesheets($user_id){
		$this->data = array_merge($this->data, $this->person_timesheets_data($user_id));
		$this->data['title'] = 'FMS - Approved Timesheets - ' . $this->data['person_name'];
		$this->load->view('pages/person_timesheets', $this->data);
	}

	/** The same selection as one PDF: a summary page, then each month's signed timesheet. */
	public function personTimesheetsPDF($user_id){
		$v = $this->person_timesheets_data($user_id);
		if(!$v['months']){
			show_error('There is no approved timesheet for this period.', 404);
		}
		if(function_exists('set_time_limit')){
			@set_time_limit(180);
		}

		// Each month exactly as its own PDF; their styles are the same, so one copy is kept
		$style = '';
		$pages = array();
		foreach($v['months'] as $m){
			$ts = $this->fmsm_enhanced->get_timesheet_by_id($m['timesheet_id']);
			if($ts['total_hours'] === NULL){
				$ts['total_hours'] = $m['hours'];   // older rows without a stored total
			}
			$html = $this->generateTimesheetPDF($ts, $this->fmsm_enhanced->get_timesheet_details($ts['timesheet_id']),
				$this->fmsm_enhanced->get_timesheet_work_package_summary($ts['timesheet_id']));
			if($style === '' && preg_match('#<style[^>]*>(.*?)</style>#s', $html, $sm)){
				$style = $sm[1];
			}
			if(preg_match('#<body[^>]*>(.*)</body>#s', $html, $bm)){
				$pages[] = $bm[1];
			}
		}

		$html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>' . $style . $this->person_summary_pdf_css() . '</style></head><body>'
		      . $this->person_summary_pdf_html($v);
		foreach($pages as $page){
			$html .= '<div style="page-break-before: always;">' . $page . '</div>';
		}
		$html .= '</body></html>';

		require_once APPPATH . '../vendor/autoload.php';
		try {
			$dompdf = new \Dompdf\Dompdf();
			$dompdf->set_option('enable_remote', true);
			$dompdf->load_html($html);
			$dompdf->render();
		} catch(Exception $e) {
			show_error('Error generating PDF: ' . $e->getMessage(), 500);
			return;
		}
		$name = preg_replace('/[^A-Za-z0-9]+/', '-', trim($v['person_name'])) ?: 'Staff';
		$dompdf->stream('Approved-Timesheets-' . trim($name, '-') . '-' . ($v['year'] === 'all' ? 'all-time' : $v['year']) . '.pdf', array('Attachment' => 0));
	}

	/**
	 * Who may see all approved timesheets of a person: the person, Super Admins and Admins,
	 * and the coordinators of the person's partner.
	 */
	private function can_view_person_timesheets($person){
		if((int)$person['user_id'] === (int)$this->session->userdata('fms_user_id') || $this->auth_manager->is_admin()){
			return TRUE;
		}
		$partner_id = (int)$this->session->userdata('fms_partner_id');
		return $this->auth_manager->is_coordinator() && $partner_id > 0 && (int)$person['partner_id'] === $partner_id;
	}

	/** Everything the approved-timesheets page and its PDF show, for the ?year= asked. */
	private function person_timesheets_data($user_id){
		$m      = $this->fmsm_enhanced;
		$person = $m->get_user_by_id((int)$user_id);
		if(!$person){
			show_error('Person not found.', 404);
		}
		if(!$this->can_view_person_timesheets($person)){
			show_error('Access Denied: you can only see the timesheets of your own institution.', 403);
		}
		$own = (int)$person['user_id'] === (int)$this->session->userdata('fms_user_id');
		// A coordinator sees only the timesheets of their own partner (as on the Timesheets page)
		$scope = (!$own && !$this->auth_manager->is_admin()) ? (int)$this->session->userdata('fms_partner_id') : NULL;
		$approved = $m->get_all_timesheets((int)$person['user_id'], $scope, 'approved');

		$years = array();
		foreach($approved as $t) $years[(int)$t['year']] = TRUE;
		krsort($years);
		$years = array_keys($years);
		$asked = (string)$this->input->get('year');
		$year  = $asked === 'all' ? 'all' : (in_array((int)$asked, $years, TRUE) ? (int)$asked : ($years ? $years[0] : 'all'));

		$selected = array_values(array_filter($approved, function($t) use ($year){
			return $year === 'all' || (int)$t['year'] === $year;
		}));
		usort($selected, function($a, $b){
			return ((int)$a['year'] * 100 + (int)$a['month']) - ((int)$b['year'] * 100 + (int)$b['month']);
		});

		// Work packages in order; any other code found in the entries is added after them
		$wps = array();
		foreach($m->dashboard_work_packages() as $w){
			$wps[strtoupper(trim($w['code']))] = $w['name'];
		}
		$details = array();
		foreach($m->get_timesheet_details_for(array_column($selected, 'timesheet_id')) as $d){
			$details[(int)$d['timesheet_id']][] = $d;
		}

		$approvers = array();
		$months = array();
		$wp_totals = array_fill_keys(array_keys($wps), 0);
		$year_totals = array();
		$total = 0;
		$categories = array();
		foreach($selected as $t){
			$tid = (int)$t['timesheet_id'];
			$by_wp = array();
			$hours = 0;
			foreach($details[$tid] ?? array() as $d){
				$code = strtoupper(trim((string)$d['work_package']));
				$code = $code !== '' ? $code : '—';
				$h    = (float)$d['hours'];
				$by_wp[$code] = ($by_wp[$code] ?? 0) + $h;
				$wp_totals[$code] = ($wp_totals[$code] ?? 0) + $h;
				$hours += $h;
			}
			$aid = (int)$t['approved_by'];
			if($aid && !isset($approvers[$aid])){
				$a = $m->get_user_by_id($aid);
				$approvers[$aid] = $a ? trim($a['first_name'] . ' ' . $a['last_name']) : '';
			}
			$y = (int)$t['year'];
			$year_totals[$y] = ($year_totals[$y] ?? 0) + $hours;
			$total += $hours;
			if(trim((string)$t['staff_category']) !== '') $categories[trim($t['staff_category'])] = TRUE;
			$months[] = array(
				'timesheet_id' => $tid,
				'year'         => $y,
				'month'        => (int)$t['month'],
				'label'        => date('F Y', mktime(0, 0, 0, (int)$t['month'], 1, $y)),
				'category'     => (string)$t['staff_category'],
				'hours'        => $hours,
				'by_wp'        => $by_wp,
				'approved_by'  => ($t['approver_signature_name'] ?? '') !== '' ? $t['approver_signature_name'] : ($approvers[$aid] ?? ''),
				'approved_at'  => $t['approved_at'],
				'comments'     => (string)$t['comments'],
				'entries'      => $details[$tid] ?? array(),
			);
		}
		$wp_names = $wps;
		foreach(array_keys($wp_totals) as $code){
			if(!isset($wp_names[$code])) $wp_names[$code] = $code === '—' ? 'No work package' : $code;
		}

		// People this user may switch to (coordinators: their partner; admins: everyone)
		$people = array();
		if($this->auth_manager->is_admin()){
			$people = $m->get_people_with_approved_timesheets(NULL);
		} elseif($this->auth_manager->is_coordinator() && (int)$this->session->userdata('fms_partner_id') > 0){
			$people = $m->get_people_with_approved_timesheets((int)$this->session->userdata('fms_partner_id'));
		}

		$first = $months ? $months[0]['label'] : '';
		$last  = $months ? $months[count($months) - 1]['label'] : '';
		return array(
			'person'       => $person,
			'person_name'  => trim($person['first_name'] . ' ' . $person['last_name']),
			'is_own'       => $own,
			'years'        => $years,
			'year'         => $year,
			'period_label' => $year === 'all' ? 'All time' . ($months ? ' (' . ($first === $last ? $first : $first . ' – ' . $last) . ')' : '') : (string)$year,
			'months'       => $months,
			'wp_names'     => $wp_names,
			'wp_totals'    => $wp_totals,
			'year_totals'  => $year_totals,
			'total_hours'  => $total,
			'categories'   => array_keys($categories),
			'people'       => $people,
		);
	}

	private function person_summary_pdf_css(){
		return '
			.ps-title { font-size: 15px; font-weight: bold; color: #0b3a50; margin: 6px 0 2px; }
			.ps-sub { font-size: 10px; color: #555; margin: 0 0 10px; }
			.ps-info { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
			.ps-info td { font-size: 9.5px; padding: 4px 6px; border: 1px solid #dde3ea; }
			.ps-info td.k { background: #f3f6f9; font-weight: bold; width: 22%; }
			.ps-grid { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
			.ps-grid th, .ps-grid td { font-size: 8.5px; padding: 3px 4px; border: 1px solid #dde3ea; text-align: right; }
			.ps-grid th { background: #0b3a50; color: #fff; }
			.ps-grid th.l, .ps-grid td.l { text-align: left; }
			.ps-grid tr.ps-sum td { background: #eef3f7; font-weight: bold; }
			.ps-grid tr.ps-total td { background: #dfe9f1; font-weight: bold; }
			.ps-note { font-size: 8.5px; color: #666; }';
	}

	/** First page of the PDF: who, which period, hours per month and work package. */
	private function person_summary_pdf_html($v){
		$e = function($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
		$h = function($x){ return number_format((float)$x, 2); };
		$codes = array_keys($v['wp_names']);
		$p = $v['person'];
		$html = '<div class="container"><div class="pdf-logo-bar"><div class="pdf-logo-bar-left">' . $this->get_pdf_logo_html('52px') . '</div>'
		      . '<div class="pdf-logo-bar-right"><h2>Approved Timesheets</h2><p>ERASMUS+ GREATER — Growing Rwanda Energy Awareness Through highER education</p></div></div>'
		      . '<p class="ps-title">' . $e($v['person_name']) . ' – ' . $e($v['period_label']) . '</p>'
		      . '<p class="ps-sub">Every approved monthly timesheet of this period. Each month follows on its own page, as signed.</p>'
		      . '<table class="ps-info">'
		      . '<tr><td class="k">Project</td><td>GREATER – 101083081 ERASMUS-EDU-2022-CBHE</td><td class="k">Organization</td><td>' . $e($p['partner_name'] ?? '') . '</td></tr>'
		      . '<tr><td class="k">Employee</td><td>' . $e($v['person_name']) . '</td><td class="k">Staff category</td><td>' . $e(implode(', ', $v['categories']) ?: 'N/A') . '</td></tr>'
		      . '<tr><td class="k">Approved months</td><td>' . count($v['months']) . '</td><td class="k">Total hours</td><td>' . $h($v['total_hours']) . ' hours</td></tr>'
		      . '</table>';
		$html .= '<table class="ps-grid"><thead><tr><th class="l">Month</th>';
		foreach($codes as $c) $html .= '<th>' . $e($c) . '</th>';
		$html .= '<th>Total</th></tr></thead><tbody>';
		$prev = NULL;
		foreach($v['months'] as $i => $m){
			$html .= '<tr><td class="l">' . $e($m['label']) . '</td>';
			foreach($codes as $c) $html .= '<td>' . (isset($m['by_wp'][$c]) ? $h($m['by_wp'][$c]) : '') . '</td>';
			$html .= '<td><strong>' . $h($m['hours']) . '</strong></td></tr>';
			$next = $v['months'][$i + 1] ?? NULL;
			if($v['year'] === 'all' && count($v['year_totals']) > 1 && (!$next || $next['year'] !== $m['year'])){
				$html .= '<tr class="ps-sum"><td class="l">Total ' . $m['year'] . '</td><td colspan="' . count($codes) . '"></td><td>' . $h($v['year_totals'][$m['year']]) . '</td></tr>';
			}
		}
		$html .= '<tr class="ps-total"><td class="l">Total</td>';
		foreach($codes as $c) $html .= '<td>' . $h($v['wp_totals'][$c] ?? 0) . '</td>';
		$html .= '<td>' . $h($v['total_hours']) . '</td></tr></tbody></table>';
		$html .= '<p class="ps-note">';
		foreach($codes as $c) $html .= $e($c) . ' = ' . $e($v['wp_names'][$c]) . '. ';
		$html .= 'Generated ' . date('j F Y, H:i') . '.</p></div>';
		return $html;
	}

	public function downloadTimesheetPDF($timesheet_id){
		// Get the timesheet
		$timesheet = $this->fmsm_enhanced->get_timesheet_by_id($timesheet_id);

		if(!$timesheet){
			show_error('Timesheet not found.', 404);
		}

		// Check access: whoever may view it (its owner, admins, and coordinators of its partner)
		if(!$this->can_view_timesheet($timesheet)){
			show_error('Access Denied', 403);
		}

		// Get timesheet details
		$timesheet_details = $this->fmsm_enhanced->get_timesheet_details($timesheet_id);
		$work_package_summary = $this->fmsm_enhanced->get_timesheet_work_package_summary($timesheet_id);

		// Load dompdf library
		require_once APPPATH . '../vendor/autoload.php';

		try {
			$dompdf = new \Dompdf\Dompdf();
			$dompdf->set_option('enable_remote', true);
		} catch(Exception $e) {
			show_error('PDF Library Error: ' . $e->getMessage(), 500);
			return;
		}

		// Build HTML content
		try {
			$html = $this->generateTimesheetPDF($timesheet, $timesheet_details, $work_package_summary);

			if(empty($html)){
				show_error('Failed to generate PDF content', 500);
				return;
			}

			$dompdf->load_html($html);
			$dompdf->render();

			// Generate filename
			$filename = 'Timesheet-' . $timesheet['first_name'] . '-' . $timesheet['last_name'] . '-' . $timesheet['year'] . '-' . $timesheet['month'] . '.pdf';

			// Output PDF
			$dompdf->stream($filename, array('Attachment' => 0));
		} catch(Exception $e) {
			show_error('Error generating PDF: ' . $e->getMessage(), 500);
		}
	}

	/** Returns an <img> tag with the GREATER logo embedded as base64 */
	private function get_pdf_logo_html($max_height = '55px'){
		$logo_path = FCPATH . 'assets/img/greater_logo.png';
		if(file_exists($logo_path)){
			$b64 = base64_encode(file_get_contents($logo_path));
			return '<img src="data:image/png;base64,'.$b64.'" style="max-height:'.$max_height.';width:auto;" alt="GREATER" />';
		}
		return '<span style="font-weight:bold;font-size:16px;color:#696cff;">GREATER</span>';
	}

	private function generateTimesheetPDF($timesheet, $details, $summary){
		$months = array(1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June',
		                7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December');
		$month_name = isset($months[$timesheet['month']]) ? $months[$timesheet['month']] : $timesheet['month'];

		// Work package labels
		$wp_labels = array(
			'WP1' => 'WP1 - Management and coordination',
			'WP2' => 'WP2 - Collaboration design',
			'WP3' => 'WP3 - Infrastructures',
			'WP4' => 'WP4 - Curricula design',
			'WP5' => 'WP5 - Training and coaching',
			'WP6' => 'WP6 - Transfer methodologies',
			'WP7' => 'WP7 - Impact and dissemination'
		);

		$logo_html = $this->get_pdf_logo_html('52px');

		$html = '<!DOCTYPE html>
		<html>
		<head>
			<meta charset="UTF-8">
			<style>
				* { margin: 0; padding: 0; box-sizing: border-box; }
				body { font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; font-size: 11px; color: #333; line-height: 1.4; }
				.container { max-width: 100%; margin: 0 auto; padding: 20px; }
				h4 { font-size: 13px; font-weight: 600; margin-top: 20px; margin-bottom: 12px; color: #212529; }
				h5 { font-size: 12px; font-weight: 600; margin-bottom: 10px; color: #212529; }
				.pdf-logo-bar { display:table; width:100%; border-bottom:3px solid #696cff; padding-bottom:10px; margin-bottom:18px; }
				.pdf-logo-bar-left { display:table-cell; vertical-align:middle; width:180px; }
				.pdf-logo-bar-right { display:table-cell; vertical-align:middle; text-align:right; }
				.pdf-logo-bar-right h2 { font-size:15px; color:#333; margin:0; font-weight:700; }
				.pdf-logo-bar-right p  { font-size:9px; color:#696cff; margin:2px 0 0 0; letter-spacing:.5px; }

				.card { border: 1px solid #e3e6f0; border-radius: 4px; margin-bottom: 20px; }
				.card-header { background-color: #f8f9fa; border-bottom: 1px solid #e3e6f0; padding: 12px 15px; }
				.card-header h5 { margin: 0; font-size: 12px; font-weight: 600; }
				.card-body { padding: 15px; }

				.row { display: table; width: 100%; margin-bottom: 10px; }
				.col-md-3 { display: table-cell; width: 25%; padding: 8px; vertical-align: top; }
				.col-md-12 { display: table-cell; width: 100%; padding: 8px; }

				.info-text { margin-bottom: 8px; }
				.info-text p { margin: 0 0 3px 0; font-size: 11px; }
				.info-text strong { font-weight: 600; }

				table { width: 100%; border-collapse: collapse; margin: 10px 0; font-size: 10px; }
				thead { background-color: #f8f9fa; display: table-header-group; }
				th { border: 1px solid #dee2e6; padding: 8px; text-align: left; font-weight: 600; font-size: 10px; }
				td { border: 1px solid #dee2e6; padding: 8px; }
				tbody tr:nth-child(even) { background-color: #f8f9fa; }
				tbody tr { page-break-inside: avoid; }
				tfoot { background-color: #f1f3f5; font-weight: 600; display: table-footer-group; }
				tfoot th { background-color: #f1f3f5; }

				/* Add margin to all pages - this creates space at top of each page */
				@page { margin: 60px 25px 30px 25px; }

				.badge { display: inline-block; padding: 4px 8px; border-radius: 3px; font-size: 10px; font-weight: 600; }
				.badge-success { background-color: #d4edda; color: #155724; }
				.badge-danger { background-color: #f8d7da; color: #721c24; }
				.badge-warning { background-color: #fff3cd; color: #856404; }
				.badge-secondary { background-color: #e2e3e5; color: #383d41; }

				.flex-between { display: flex; justify-content: space-between; align-items: center; }
				.mb-0 { margin-bottom: 0; }
				.mb-1 { margin-bottom: 4px; }
				.mt-3 { margin-top: 15px; }

				.signature-section { margin-top: 30px; float: right; text-align: left; width: 300px; }
				.signature-table { width: 100%; margin-top: 30px; page-break-inside: avoid; }
				.signature-table td { width: 50%; border: none; padding: 0 10px 0 0; vertical-align: top; background: none; }
				.signature-image { max-width: 200px; max-height: 100px; margin: 15px 0; }
				.signature-line { border-top: 1px solid #333; width: 250px; margin-top: 30px; margin-bottom: 5px; }
				.signature-label { font-size: 9px; color: #666; }

				.alert { padding: 12px 15px; border-radius: 4px; margin: 15px 0; border-left: 4px solid; }
				.alert-info { background-color: #d1ecf1; border-left-color: #0c5460; color: #0c5460; }

				/* Approved Stamp */
				.approved-stamp {
					position: absolute;
					top: 15px;
					right: 20px;
					border: 3px solid #28a745;
					color: #28a745;
					font-size: 18px;
					font-weight: bold;
					padding: 8px 20px;
					text-transform: uppercase;
					border-radius: 8px;
					opacity: 0.7;
					transform: rotate(30deg);
					letter-spacing: 2px;
				}

				/* Page break before Daily Entries */
				.page-break-before {
					page-break-before: always;
					margin-top: 30px;
				}

				/* Position relative for stamp positioning */
				.position-relative {
					position: relative;
				}

				/* Add top margin to sections after page break */
				.section-spacing {
					margin-top: 30px;
				}
			</style>
		</head>
		<body>
			<div class="container">
				<!-- Logo banner -->
				<div class="pdf-logo-bar">
					<div class="pdf-logo-bar-left">'.$logo_html.'</div>
					<div class="pdf-logo-bar-right">
						<h2>Timesheet for Project Outputs</h2>
						<p>ERASMUS+ GREATER — Growing Rwanda Energy Awareness Through highER education</p>
					</div>
				</div>
				<!-- Timesheet Header Info -->
				<div class="card position-relative">
					<div class="card-header">
						<h5 class="mb-0">Staff Information</h5>
					</div>
					<div class="card-body">
						<div class="row">
							<div class="col-md-3">
								<div class="info-text">
									<p class="mb-1"><strong>Project Name:</strong></p>
									<p>GREATER – Growing Rwanda Energy Awareness Through highER education</p>
								</div>
							</div>
							<div class="col-md-3">
								<div class="info-text">
									<p class="mb-1"><strong>Project ID:</strong></p>
									<p>101083081 ERASMUS-EDU-2022-CBHE</p>
								</div>
							</div>
							<div class="col-md-3">
								<div class="info-text">
									<p class="mb-1"><strong>Employee:</strong></p>
									<p>' . htmlspecialchars((string)$timesheet['first_name'] . ' ' . $timesheet['last_name']) . '</p>
								</div>
							</div>
							<div class="col-md-3">
								<div class="info-text">
									<p class="mb-1"><strong>Organization:</strong></p>
									<p>' . htmlspecialchars((string)$timesheet['partner_name']) . '</p>
								</div>
							</div>
						</div>
						<div class="row mt-3">
							<div class="col-md-3">
								<div class="info-text">
									<p class="mb-1"><strong>Staff Category:</strong></p>
									<p>' . htmlspecialchars((string)$timesheet['staff_category']) . '</p>
								</div>
							</div>
							<div class="col-md-3">
								<div class="info-text">
									<p class="mb-1"><strong>Period:</strong></p>
									<p>' . $month_name . ' ' . $timesheet['year'] . '</p>
								</div>
							</div>
							<div class="col-md-3">
								<div class="info-text">
									<p class="mb-1"><strong>Total Hours:</strong></p>
									<p style="color: #0066cc; font-weight: 600;">' . number_format((float)$timesheet['total_hours'], 2) . ' hours</p>
								</div>
							</div>
							<div class="col-md-3">
								<div class="info-text">
									<p class="mb-1"><strong>Submitted:</strong></p>
									<p>' . (!empty($timesheet['submitted_at']) ? date('M d, Y', strtotime($timesheet['submitted_at'])) : 'Not submitted') . '</p>
								</div>
							</div>
						</div>' . (!empty($timesheet['comments']) ? '
						<div class="row mt-3">
							<div class="col-md-12">
								<div class="alert alert-info">
									<strong>Comments:</strong>
									<p style="margin-top: 8px; margin-bottom: 0;">' . htmlspecialchars((string)$timesheet['comments']) . '</p>
								</div>
							</div>
						</div>' : '') . '
					</div>
					' . ($timesheet['status'] == 'approved' ? '<div class="approved-stamp">Approved</div>' : '') . '
				</div>

				<!-- Work Package Summary -->
				<div class="card section-spacing">
					<div class="card-header">
						<h5 class="mb-0">Summary by Work Package</h5>
					</div>
					<div class="card-body">
						<table>
							<thead>
								<tr>
									<th style="width: 75%;">Work Package</th>
									<th style="width: 25%;">Hours</th>
								</tr>
							</thead>
							<tbody>';

		if(!empty($summary)){
			foreach($summary as $wp){
				$wp_label = isset($wp_labels[$wp['work_package']]) ? $wp_labels[$wp['work_package']] : $wp['work_package'];
				$html .= '<tr>
					<td>' . htmlspecialchars((string)$wp_label) . '</td>
					<td>' . number_format((float)$wp['total_hours'], 2) . '</td>
				</tr>';
			}
		} else {
			$html .= '<tr><td colspan="2" style="text-align: center;">No work package data available</td></tr>';
		}

		$html .= '</tbody>
							<tfoot>
								<tr>
									<th>Total</th>
									<th>' . number_format((float)$timesheet['total_hours'], 2) . ' hours</th>
								</tr>
							</tfoot>
						</table>
					</div>
				</div>

				<!-- Daily Time Entries -->
				<div class="card page-break-before">
					<div class="card-header">
						<h5 class="mb-0">Daily Time Entries</h5>
					</div>
					<div class="card-body">
						<table>
							<thead>
								<tr>
									<th style="width: 12%;">Date</th>
									<th style="width: 10%;">Hours</th>
									<th style="width: 28%;">Work Package</th>
									<th style="width: 50%;">Comments</th>
								</tr>
							</thead>
							<tbody>';

		if(!empty($details)){
			foreach($details as $detail){
				$wp_label = isset($wp_labels[$detail['work_package']]) ? $wp_labels[$detail['work_package']] : $detail['work_package'];
				$html .= '<tr>
					<td>' . date('d/m/Y', strtotime($detail['date'])) . '</td>
					<td>' . number_format((float)$detail['hours'], 2) . '</td>
					<td>' . htmlspecialchars((string)$wp_label) . '</td>
					<td>' . htmlspecialchars((string)$detail['activity_description']) . '</td>
				</tr>';
			}
		} else {
			$html .= '<tr><td colspan="4" style="text-align: center;">No daily entries found</td></tr>';
		}

		$html .= '</tbody>
						</table>
					</div>
				</div>';

		// Signatures: the staff member's on the left, the approver's on the right
		$staff_block = '';
		$staff_signature = $this->timesheet_signature_file($timesheet);
		if($staff_signature){
			$signed_at = !empty($timesheet['signature_date']) ? $timesheet['signature_date'] : $timesheet['submitted_at'];
			$staff_block = '
						<h5>Signed By:</h5>
						<img src="' . $this->image_data_uri($staff_signature) . '" class="signature-image" alt="Staff Signature" />
						<p style="margin:5px 0;font-size:11px;"><strong>Name:</strong> ' . htmlspecialchars((string)$this->person_name($timesheet)) . '</p>
						<p style="margin:5px 0;font-size:11px;"><strong>Date Signed:</strong> ' . (!empty($signed_at) ? date('F j, Y', strtotime($signed_at)) : 'N/A') . '</p>';
		}
		$approver_block = '';

		// Approver signature: saved with the timesheet when approved, else the approver's current one
		$signature_data = null;

		if(!empty($timesheet['approver_signature_file'])){
			// Use signature data saved with the timesheet
			$signature_data = array(
				'signature_name' => $timesheet['approver_signature_name'],
				'position' => $timesheet['approver_signature_position'],
				'organization' => $timesheet['approver_signature_organization'],
				'signature_file' => $timesheet['approver_signature_file']
			);
		} else if(!empty($timesheet['approved_by'])){
			// Fetch approver's current signature from settings
			$signature_data = $this->fmsm_enhanced->get_signature_by_user_id($timesheet['approved_by']);
		}

		if($signature_data && !empty($signature_data['signature_file'])){
			// Convert approver signature image to base64 for PDF embedding
			$approver_sig_path = FCPATH . 'assets/signatures/' . $signature_data['signature_file'];
			$approver_sig_base64 = '';

			if(file_exists($approver_sig_path)){
				$approver_sig_base64 = $this->image_data_uri($approver_sig_path);
			}

			if(!empty($approver_sig_base64)){
				$approver_block = '
						<h5>Approved By:</h5>
						<img src="' . $approver_sig_base64 . '" class="signature-image" alt="Approver Signature" />
						<p style="margin:5px 0;font-size:11px;"><strong>Name:</strong> ' . htmlspecialchars((string)$signature_data['signature_name']) . '</p>
						<p style="margin:5px 0;font-size:11px;"><strong>Position:</strong> ' . htmlspecialchars((string)$signature_data['position']) . '</p>';

				if(!empty($signature_data['organization'])){
					$approver_block .= '<p style="margin:5px 0;font-size:11px;"><strong>Organization:</strong> ' . htmlspecialchars((string)$signature_data['organization']) . '</p>';
				}

				$approver_block .= '<p style="margin:5px 0;font-size:11px;"><strong>Date Approved:</strong> ' . (!empty($timesheet['approved_at']) ? date('F j, Y', strtotime($timesheet['approved_at'])) : 'N/A') . '</p>';
			}
		}

		if($staff_block || $approver_block){
			$html .= '
				<table class="signature-table"><tr>
					<td>' . $staff_block . '</td>
					<td>' . $approver_block . '</td>
				</tr></table>';
		}

		$html .= '
			</div>

		</body>
		</html>';

		return $html;
	}

	public function uploadTimesheetSignature(){
		// Validate request
		if(!$this->input->is_ajax_request() || $this->input->method() != 'post'){
			echo json_encode(array('success' => false, 'message' => 'Invalid request'));
			return;
		}

		$timesheet_id = $this->input->post('timesheet_id');
		$timesheet = $this->fmsm_enhanced->get_timesheet_by_id($timesheet_id);

		if(!$timesheet){
			echo json_encode(array('success' => false, 'message' => 'Timesheet not found'));
			return;
		}

		// Check access
		$user_id = $this->session->userdata('fms_user_id');
		if($timesheet['user_id'] != $user_id && !$this->auth_manager->is_admin()){
			echo json_encode(array('success' => false, 'message' => 'Access denied'));
			return;
		}

		// Handle file upload
		if(empty($_FILES['signature_image']['name'])){
			echo json_encode(array('success' => false, 'message' => 'No file uploaded'));
			return;
		}

		$config['upload_path'] = './assets/uploads/signatures/';
		$config['allowed_types'] = 'gif|jpg|jpeg|png';
		$config['max_size'] = 5120; // 5MB
		$config['file_name'] = 'signature-' . $timesheet_id . '-' . time() . '.png';

		// Create directory if it doesn't exist
		if(!is_dir($config['upload_path'])){
			mkdir($config['upload_path'], 0755, true);
		}

		$this->upload->initialize($config);

		if(!$this->upload->do_upload('signature_image')){
			echo json_encode(array('success' => false, 'message' => $this->upload->display_errors()));
			return;
		}

		$upload_data = $this->upload->data();
		$signature_path = 'assets/uploads/signatures/' . $upload_data['file_name'];

		// Update timesheet with signature
		$update_data = array(
			'signature_image' => $signature_path,
			'signature_date' => date('Y-m-d H:i:s')
		);

		if($this->fmsm_enhanced->update_timesheet($timesheet_id, $update_data)){
			echo json_encode(array('success' => true, 'message' => 'Signature uploaded successfully'));
		} else {
			echo json_encode(array('success' => false, 'message' => 'Failed to save signature'));
		}
	}

	public function editTimesheet($timesheet_id){
		// Get the timesheet
		$timesheet = $this->fmsm_enhanced->get_timesheet_by_id($timesheet_id);

		if(!$timesheet){
			show_error('Timesheet not found.', 404);
		}

		// The owner, admins and the partner's coordinators, until it is approved
		if(!$this->can_view_timesheet($timesheet)){
			show_error('Access Denied: You cannot edit this timesheet.', 403);
		}
		if(!$this->can_change_timesheet($timesheet)){
			$this->session->set_flashdata('error', 'This timesheet is approved, so it can no longer be changed.');
			redirect('viewTimesheet/' . (int)$timesheet_id);
			return;
		}

		// Get timesheet details (daily entries)
		$timesheet_details = $this->fmsm_enhanced->get_timesheet_details($timesheet_id);

		$this->data["title"] = "FMS - Edit Timesheet";
		$this->data['timesheet'] = $timesheet;
		$this->data['timesheet_details'] = $timesheet_details;
		// The month follows the dates; other months this person already has can't be reused
		$this->data['taken_months'] = $this->taken_timesheet_months($timesheet['user_id'], $timesheet_id);

		$this->load->view('pages/edittimesheet', $this->data);
	}

	public function updateTimesheet($timesheet_id){
		// Get the timesheet
		$timesheet = $this->fmsm_enhanced->get_timesheet_by_id($timesheet_id);

		if(!$timesheet){
			show_error('Timesheet not found.', 404);
		}

		// Same rule as the edit page: until it is approved
		if(!$this->can_view_timesheet($timesheet)){
			show_error('Access Denied: You cannot edit this timesheet.', 403);
		}
		if(!$this->can_change_timesheet($timesheet)){
			$this->session->set_flashdata('error', 'This timesheet is approved, so it can no longer be changed.');
			redirect('viewTimesheet/' . (int)$timesheet_id);
			return;
		}

		// Daily entries; a timesheet covers one month, taken from the dates
		$back = 'editTimesheet/' . $timesheet_id;
		$grouped = $this->timesheet_entries_by_month();
		if(isset($grouped['error'])){
			$this->session->set_flashdata('error', htmlspecialchars($grouped['error']));
			redirect($back);
			return;
		}
		$months = $grouped['months'];
		if(!$months){
			$this->session->set_flashdata('error', 'Please add at least one daily entry with hours.');
			redirect($back);
			return;
		}
		if(count($months) > 1){
			$this->session->set_flashdata('error', 'A timesheet covers one month, but these dates fall in '
				. $this->join_labels(array_column($months, 'label'))
				. '. Keep one month here and add the other dates with New Timesheet.');
			redirect($back);
			return;
		}
		$m = reset($months);
		$key = sprintf('%04d-%02d', $m['year'], $m['month']);
		$taken = $this->taken_timesheet_months($timesheet['user_id'], $timesheet_id);
		if(isset($taken[$key])){
			$this->session->set_flashdata('error', 'There is already another timesheet for ' . $m['label']
				. '. Change that one instead, or keep this timesheet\'s dates in '
				. $this->month_label($timesheet['year'], $timesheet['month']) . '.');
			redirect($back);
			return;
		}

		$this->db->trans_start();
		$this->rewrite_timesheet($timesheet, $m, $this->input->post('staff_category'), date('Y-m-d H:i:s'));
		$this->db->trans_complete();

		if($this->db->trans_status() === FALSE){
			$this->session->set_flashdata('error', 'Failed to update timesheet.');
			redirect($back);
			return;
		}
		$this->session->set_flashdata('success', 'Timesheet for ' . $m['label'] . ' updated and resubmitted.');
		redirect('timesheets');
	}

	/**
	 * Delete a timesheet that is not approved yet, with its daily entries, so it
	 * can be started again. Same people as editing. AJAX POST only, so a link or
	 * a cross-site form cannot delete anything.
	 */
	public function deleteTimesheet($timesheet_id){
		header('Content-Type: application/json');
		if($this->input->method() !== 'post' || !$this->input->is_ajax_request()){
			set_status_header(405);
			echo json_encode(['success' => false, 'message' => 'Invalid request.']); return;
		}

		$timesheet = $this->fmsm_enhanced->get_timesheet_by_id((int)$timesheet_id);
		if(!$timesheet){
			set_status_header(404);
			echo json_encode(['success' => false, 'message' => 'This timesheet does not exist any more.']); return;
		}
		if(!$this->can_view_timesheet($timesheet)){
			set_status_header(403);
			echo json_encode(['success' => false, 'message' => 'You cannot delete this timesheet.']); return;
		}
		if(!$this->can_change_timesheet($timesheet)){
			set_status_header(409);
			echo json_encode(['success' => false, 'message' => 'This timesheet is approved, so it cannot be deleted.']); return;
		}

		$label = $this->month_label($timesheet['year'], $timesheet['month']);
		$who   = $this->person_name($timesheet);
		if(!$this->fmsm_enhanced->delete_timesheet((int)$timesheet_id)){
			echo json_encode(['success' => false, 'message' => 'Could not delete the timesheet. Please try again.']); return;
		}
		$this->fmsm_enhanced->log_activity($this->session->userdata('fms_user_id'), 'delete_timesheet', 'timesheet', (int)$timesheet_id,
			'Deleted the ' . $timesheet['status'] . ' timesheet for ' . $label . ' of ' . $who . ' (' . number_format((float)$timesheet['total_hours'], 2) . ' h)');

		$message = 'Timesheet for ' . $label . ' deleted.';
		$this->session->set_flashdata('success', $message);
		echo json_encode(['success' => true, 'message' => $message, 'redirect' => base_url('timesheets')]);
	}

	public function newExpense(){
		// Only coordinators and admins can upload expenses
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: You do not have permission to upload expenses.', 403);
		}

		$this->data["title"] = "FMS - New Expense";
		$this->data["uid"] = $this->generateUID();

		// Get all partners for super admin/admin
		if($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin()){
			$this->data['partners'] = $this->fmsm_enhanced->get_all_partners();
		}

		$this->load->view('pages/newexpense', $this->data);
	}

	public function saveExpense() {
		// Only coordinators and admins can upload expenses
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: You do not have permission to upload expenses.', 403);
		}

		// Get and validate input
		$file_name = $this->input->post('formFN', TRUE);
		$category = $this->input->post('formCategory', TRUE);
		$work_package = $this->input->post('formWorkPackage', TRUE);
		$currency = $this->input->post('formCurrency', TRUE);
		$amount = $this->input->post('formAmount', TRUE);
		$description = $this->input->post('formShortDescription', TRUE);
		$date = $this->input->post('formValidationDate', TRUE);

		// Validate required fields
		if(empty($file_name) || empty($category) || empty($work_package) || empty($currency) ||
		   empty($amount) || empty($description) || empty($date)){
			$this->session->set_flashdata('error', 'All fields are required.');
			redirect('newExpense?status=error');
			return;
		}

		// The file name is generated by the form ("<partner>-FS-<number>") and becomes the
		// file's name on disk, so accept exactly that shape, whatever the partner name's length
		$file_prefix = $this->session->userdata('fms_partner') . '-FS-';
		if(strpos($file_name, $file_prefix) !== 0 || !ctype_digit(substr($file_name, strlen($file_prefix)))){
			$this->session->set_flashdata('error', 'Invalid file name. Please reload the form and try again.');
			redirect('newExpense?status=error');
			return;
		}

		// Validate description length
		if(strlen($description) < 50 || strlen($description) > 500){
			$this->session->set_flashdata('error', 'Description must be between 50 and 500 characters.');
			redirect('newExpense?status=error');
			return;
		}

		// Validate amount is numeric and positive
		if(!is_numeric($amount) || floatval($amount) <= 0){
			$this->session->set_flashdata('error', 'Amount must be a positive number.');
			redirect('newExpense?status=error');
			return;
		}

		// Validate date format (YYYY/MM/DD from flatpickr)
		// Try both formats: YYYY/MM/DD and YYYY-MM-DD for flexibility
		$date_obj = DateTime::createFromFormat('Y/m/d', $date);
		if(!$date_obj){
			// Try alternate format
			$date_obj = DateTime::createFromFormat('Y-m-d', $date);
		}

		if(!$date_obj){
			$this->session->set_flashdata('error', 'Invalid date format. Use YYYY/MM/DD.');
			redirect('newExpense?status=error');
			return;
		}

		// Convert to standard format for database storage (YYYY-MM-DD)
		$date = $date_obj->format('Y-m-d');

		// Validate date is not in the future
		if(strtotime($date) > time()){
			$this->session->set_flashdata('error', 'Expense date cannot be in the future.');
			redirect('newExpense?status=error');
			return;
		}

		// Valid categories (lowercase to match form values)
		$valid_categories = array('travel', 'accommodation', 'subsistence', 'equipment', 'consumables',
								  'meetings', 'communication', 'other');
		if(!in_array(strtolower($category), $valid_categories)){
			$this->session->set_flashdata('error', 'Invalid category selected.');
			redirect('newExpense?status=error');
			return;
		}

		// Map short form values to display values for storage
		$category_map = array(
			'travel' => 'Travel',
			'accommodation' => 'Accommodation',
			'subsistence' => 'Subsistence',
			'equipment' => 'Equipment',
			'consumables' => 'Consumables',
			'meetings' => 'Services for Meetings',
			'communication' => 'Services for communication/promotion/dissemination',
			'other' => 'Other'
		);
		$category = $category_map[strtolower($category)];

		// Valid work packages (convert to uppercase for storage)
		$valid_wps = array('wp1', 'wp2', 'wp3', 'wp4', 'wp5', 'wp6', 'wp7');
		if(!in_array(strtolower($work_package), $valid_wps)){
			$this->session->set_flashdata('error', 'Invalid work package selected.');
			redirect('newExpense?status=error');
			return;
		}

		// Convert to uppercase for storage
		$work_package = strtoupper($work_package);

		// Map currency values to codes and validate
		$currency_map = array(
			'rwf' => 'RWF',
			'euro' => 'EUR',
			'eur' => 'EUR',
			'usd' => 'USD'
		);

		if(!isset($currency_map[strtolower($currency)])){
			$this->session->set_flashdata('error', 'Invalid currency selected.');
			redirect('newExpense?status=error');
			return;
		}

		// Convert to currency code
		$currency = $currency_map[strtolower($currency)];

		// Validate file upload
		if(!isset($_FILES['formValidationFile']) || $_FILES['formValidationFile']['error'] !== UPLOAD_ERR_OK){
			$this->session->set_flashdata('error', 'File upload error. Please try again.');
			redirect('newExpense?status=error');
			return;
		}

		// Documents and images only: any other file (a .php script, for example) could run on the server
		$file_extension = strtolower(pathinfo($_FILES['formValidationFile']['name'], PATHINFO_EXTENSION));
		if(!in_array($file_extension, array('pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png'), TRUE)){
			$this->session->set_flashdata('error', 'Only PDF, Word, Excel, JPG and PNG files can be uploaded.');
			redirect('newExpense?status=error');
			return;
		}

		// Get partner_id based on role
		if($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin()){
			$partner_id = $this->input->post('formPartnerId');
		} else {
			$partner_id = $this->session->userdata("fms_partner_id");
		}

        $data = array(
			'partner_id' => intval($partner_id),
            'FileName' => $file_name,
			'Category' => $category,
            'WorkPackage' => $work_package,
            'Currency' => $currency,  // Already mapped to proper code (RWF, EUR, USD)
            'Amount' => round(floatval($amount), 2),
            'ShortDescription' => $description,
            'Date' => $date,
			'uploaded_by' => $this->session->userdata('fms_user_id'),
			'status' => 'pending',
        );

        // Handle file upload
        $config['upload_path'] = './assets/uploads/';
        $config['allowed_types'] = 'pdf|doc|docx|xls|xlsx|jpg|jpeg|png';
        $config['max_size'] = 10240; // 10MB

        $final_file_name = $file_name . '.' . $file_extension;
        $the_file_path = './assets/uploads/' . $final_file_name;

        // Update FileName in data with extension
        $data['FileName'] = $final_file_name;

        if (move_uploaded_file($_FILES['formValidationFile']['tmp_name'], $the_file_path)) {
            // Save expense using enhanced model
			if($this->fmsm_enhanced->create_expense($data)){
				$this->session->set_flashdata('success', 'Expense uploaded successfully and pending approval.');
				redirect('expenses?status=success');
			} else {
				$this->session->set_flashdata('error', 'Failed to save expense to database.');
				redirect('newExpense?status=error');
			}
        } else {
            $error_msg = 'File upload failed. ';
            if(isset($_FILES['formValidationFile']['error'])){
                switch($_FILES['formValidationFile']['error']){
                    case UPLOAD_ERR_INI_SIZE:
                    case UPLOAD_ERR_FORM_SIZE:
                        $error_msg .= 'File too large (max 2MB).';
                        break;
                    case UPLOAD_ERR_NO_FILE:
                        $error_msg .= 'No file selected.';
                        break;
                    default:
                        $error_msg .= 'Error code: ' . $_FILES['formValidationFile']['error'];
                }
            }
            $this->session->set_flashdata('error', $error_msg);
            redirect('newExpense?status=error');
        }
    }

	public function approveExpense($expense_id){
		// Only admins can approve expenses
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin()){
			show_error('Access Denied: Only administrators can approve expenses.', 403);
		}

		$approver_id = $this->session->userdata('fms_user_id');
		$comments = $this->input->post('comments');

		// Get approver's signature configuration
		$signature = $this->fmsm_enhanced->get_signature_by_user_id($approver_id);

		if($this->fmsm_enhanced->approve_expense($expense_id, $approver_id, $comments, $signature)){
			// Notify the submitter
			$exp   = $this->fmsm_enhanced->get_expense_by_id($expense_id);
			if($exp && !empty($exp['uploaded_by'])){
				$owner = $this->fmsm_enhanced->get_user_by_id($exp['uploaded_by']);
				if($owner && !empty($owner['email'])){
					$name = trim(($owner['first_name'] ?? '') . ' ' . ($owner['last_name'] ?? ''));
					$this->fms_mailer->expense_approved($exp, $owner['email'], $name);
				}
			}
			$this->session->set_flashdata('success', 'Expense approved successfully.');
		} else {
			$this->session->set_flashdata('error', 'Failed to approve expense.');
		}

		redirect('expenses');
	}

	public function rejectExpense($expense_id){
		// Only admins can reject expenses
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin()){
			show_error('Access Denied: Only administrators can reject expenses.', 403);
		}

		$comments = $this->input->post('comments');

		if($this->fmsm_enhanced->reject_expense($expense_id, $comments)){
			// Notify the submitter
			$exp   = $this->fmsm_enhanced->get_expense_by_id($expense_id);
			if($exp && !empty($exp['uploaded_by'])){
				$owner = $this->fmsm_enhanced->get_user_by_id($exp['uploaded_by']);
				if($owner && !empty($owner['email'])){
					$name = trim(($owner['first_name'] ?? '') . ' ' . ($owner['last_name'] ?? ''));
					$this->fms_mailer->expense_rejected($exp, $owner['email'], $name, $comments ?? '');
				}
			}
			$this->session->set_flashdata('success', 'Expense rejected.');
		} else {
			$this->session->set_flashdata('error', 'Failed to reject expense.');
		}

		redirect('expenses');
	}

	public function generateReport(){
		// Only admins can generate reports
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin()){
			show_error('Access Denied: You do not have permission to generate reports.', 403);
		}

		// Get form inputs
		$from_date = $this->input->post('from_date');
		$to_date = $this->input->post('to_date');
		$partner_id = $this->input->post('partner_id');
		$status = $this->input->post('status');

		// Validate dates
		if(empty($from_date) || empty($to_date)){
			if($this->input->is_ajax_request()){
				echo json_encode(['success' => false, 'message' => 'Please select both from and to dates']);
				return;
			}
			$this->session->set_flashdata('error', 'Please select both from and to dates');
			redirect('expenses');
			return;
		}

		// Get expenses based on filters
		$expenses = $this->fmsm_enhanced->get_expenses_for_report($from_date, $to_date, $partner_id, $status);

		if(empty($expenses)){
			if($this->input->is_ajax_request()){
				echo json_encode(['success' => false, 'message' => 'No expenses found for the selected criteria']);
				return;
			}
			$this->session->set_flashdata('error', 'No expenses found for the selected criteria');
			redirect('expenses');
			return;
		}

		// Load PDF library
		require_once FCPATH . 'vendor/autoload.php';
		$dompdf = new \Dompdf\Dompdf();

		// Calculate totals by currency
		$totals = [
			'RWF'         => 0,
			'RWF_in_EUR'  => 0,   // RWF total converted to EUR via daily forex rate
			'EUR'         => 0,
			'USD'         => 0,
			'count'       => count($expenses),
			'rwf_no_rate' => 0,   // RWF rows where no forex rate was found
		];

		foreach($expenses as $expense){
			$cur = strtoupper($expense['Currency']);
			if($cur === 'RWF'){
				$totals['RWF'] += $expense['Amount'];
				if(!empty($expense['forex_rate']) && $expense['forex_rate'] > 0){
					$totals['RWF_in_EUR'] += $expense['Amount'] / $expense['forex_rate'];
				} else {
					$totals['rwf_no_rate']++;
				}
			} elseif(isset($totals[$cur])){
				$totals[$cur] += $expense['Amount'];
			}
		}

		// Get partner name if filtered
		$partner_name = 'All Partners';
		if(!empty($partner_id)){
			$partner = $this->fmsm_enhanced->get_partner_by_id($partner_id);
			if($partner){
				$partner_name = $partner['name'];
			}
		}

		// Generate HTML for PDF
		$html = $this->generate_report_html($expenses, $totals, $from_date, $to_date, $partner_name, $status);

		$dompdf->loadHtml($html);
		$dompdf->setPaper('A4', 'landscape');
		$dompdf->render();

		// Generate filename
		$filename = 'Expense_Report_' . date('Y-m-d', strtotime($from_date)) . '_to_' . date('Y-m-d', strtotime($to_date)) . '.pdf';

		// Return JSON response for AJAX request or stream for direct access
		if($this->input->is_ajax_request()){
			echo json_encode([
				'success' => true,
				'message' => 'Report generated successfully',
				'file_url' => $this->keep_report($dompdf->output(), $filename),
				'file_name' => $filename
			]);
		} else {
			// For direct access, stream the PDF
			$dompdf->stream($filename, array('Attachment' => 0));
		}
	}

	public function generateTimesheetReport(){
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied', 403);
		}

		$from_period = $this->input->post('from_period'); // YYYY-MM
		$to_period   = $this->input->post('to_period');
		$partner_id  = $this->input->post('partner_id');
		$status      = $this->input->post('status');

		if(empty($from_period) || empty($to_period)){
			echo json_encode(['success' => false, 'message' => 'Please select both From and To periods']);
			return;
		}

		$from_parts = explode('-', $from_period);
		$to_parts   = explode('-', $to_period);
		$from_year  = $from_parts[0];  $from_month = $from_parts[1];
		$to_year    = $to_parts[0];    $to_month   = $to_parts[1];

		// Coordinators can only pull their own partner
		if($this->auth_manager->is_coordinator() && !$this->auth_manager->is_admin() && !$this->auth_manager->is_super_admin()){
			$partner_id = $this->session->userdata('fms_partner_id');
		}

		$timesheets = $this->fmsm_enhanced->get_timesheets_for_report($from_year, $from_month, $to_year, $to_month, $partner_id, $status);

		if(empty($timesheets)){
			echo json_encode(['success' => false, 'message' => 'No timesheets found for the selected criteria']);
			return;
		}

		$partner_name = 'All Partners';
		if(!empty($partner_id)){
			$partner = $this->fmsm_enhanced->get_partner_by_id($partner_id);
			if($partner) $partner_name = $partner['name'];
		}

		$months = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
		           7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
		$from_label = $months[(int)$from_month].' '.$from_year;
		$to_label   = $months[(int)$to_month].' '.$to_year;

		require_once FCPATH . 'vendor/autoload.php';
		$dompdf = new \Dompdf\Dompdf();
		$html = $this->generate_timesheet_report_html($timesheets, $from_label, $to_label, $partner_name, $status);
		$dompdf->loadHtml($html);
		$dompdf->setPaper('A4', 'landscape');
		$dompdf->render();

		$filename = 'Timesheet_Report_'.str_replace(' ','_',$from_label).'_to_'.str_replace(' ','_',$to_label).'.pdf';

		echo json_encode([
			'success'  => true,
			'message'  => 'Report generated successfully',
			'file_url' => $this->keep_report($dompdf->output(), $filename),
			'file_name'=> $filename
		]);
	}

	private function generate_timesheet_report_html($timesheets, $from_label, $to_label, $partner_name, $status){
		$months      = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
		                7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
		$status_text = empty($status) ? 'All Status' : ucfirst($status);
		$logo_html   = $this->get_pdf_logo_html('48px');

		// ── Aggregate ────────────────────────────────────────────────
		$total_hours      = 0;
		$hours_by_partner = [];
		$status_counts    = [];
		$hours_by_category= [];

		foreach($timesheets as $ts){
			$h     = (float)$ts['total_hours'];
			$total_hours += $h;
			$pname = $ts['partner_name'] ?: 'Unknown';
			$hours_by_partner[$pname] = ($hours_by_partner[$pname] ?? 0) + $h;
			$s = ucfirst($ts['status']);
			$status_counts[$s] = ($status_counts[$s] ?? 0) + 1;
			$cat = $ts['staff_category'] ?: 'N/A';
			$hours_by_category[$cat] = ($hours_by_category[$cat] ?? 0) + $h;
		}
		arsort($hours_by_partner);

		// ── HTML chart helpers (pure HTML — reliable in Dompdf) ─────────

		// Horizontal bar chart
		$barChart = function($data, $title) {
			if(empty($data)) return '';
			$maxV    = max($data) ?: 1;
			$total   = array_sum($data) ?: 1;
			$barPxW  = 180; // fixed pixel width of the bar track
			$colors  = ['#696cff','#7c7fff','#9092ff','#a4a6ff','#b8baff','#ccceff'];

			$o  = '<table style="width:100%;border-collapse:collapse;">';
			// Title header
			$o .= '<tr><td colspan="3" style="background:#696cff;color:#fff;padding:9px 14px;'
			    . 'font-weight:bold;font-size:10.5px;border-radius:5px 5px 0 0;">'
			    . htmlspecialchars($title).'</td></tr>';
			$ci = 0;
			foreach($data as $lbl => $val){
				$bw    = max(4, (int)round(($val / $maxV) * $barPxW));
				$pct   = round($val / $total * 100);
				$clr   = $colors[min($ci, count($colors)-1)];
				$rowBg = ($ci % 2 === 0) ? '#f8f8ff' : '#ffffff';
				$short = mb_strlen($lbl) > 24 ? mb_substr($lbl,0,22).'…' : $lbl;
				$o .= '<tr style="background:'.$rowBg.'">';
				// Label cell
				$o .= '<td style="padding:7px 10px 7px 12px;font-size:9px;color:#444;'
				    . 'width:145px;border-bottom:1px solid #eeeefc;">'
				    . htmlspecialchars($short).'</td>';
				// Bar cell
				$o .= '<td style="padding:7px 6px;border-bottom:1px solid #eeeefc;">';
				$o .= '<div style="background:#ececf8;border-radius:4px;width:'.$barPxW.'px;height:18px;">';
				$o .= '<div style="background:'.$clr.';border-radius:4px;width:'.$bw.'px;height:18px;"></div>';
				$o .= '</div></td>';
				// Value + pct cell
				$o .= '<td style="padding:7px 12px 7px 8px;font-size:9px;text-align:right;'
				    . 'border-bottom:1px solid #eeeefc;white-space:nowrap;">'
				    . '<strong style="color:#1565c0;">'.number_format($val,1).'h</strong>'
				    . '&nbsp;<span style="color:#aaa;font-size:8px;">'.$pct.'%</span>'
				    . '</td>';
				$o .= '</tr>';
				$ci++;
			}
			$o .= '</table>';
			return $o;
		};

		// Status distribution — coloured stat boxes + mini legend rows
		$htmlBar = $barChart($hours_by_partner, 'Hours by Institution');

		// ── Counts for stat cards ────────────────────────────────────
		$cnt_approved  = $status_counts['Approved']  ?? 0;
		$cnt_submitted = $status_counts['Submitted'] ?? 0;
		$cnt_rejected  = $status_counts['Rejected']  ?? 0;

		// ── Signature ────────────────────────────────────────────────
		$user_id   = $this->session->userdata('fms_user_id');
		$signature = $this->fmsm_enhanced->get_signature_by_user_id($user_id);

		// ── HTML ─────────────────────────────────────────────────────
		$html  = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Timesheet Report</title>';
		$html .= '<style>
			*{margin:0;padding:0;box-sizing:border-box}
			body{font-family:Arial,Helvetica,sans-serif;font-size:10.5px;color:#333;background:#fff;
			     line-height:1.45}

			/* ── Page margins handled by wrapper div ── */
			@page{margin:0}

			/* ── Header bar ── */
			.hdr{display:table;width:100%;border-bottom:3px solid #696cff;
			     padding-bottom:14px;margin-bottom:20px}
			.hdr-l{display:table-cell;vertical-align:middle;width:175px}
			.hdr-r{display:table-cell;vertical-align:middle;text-align:right}
			.hdr-r h1{font-size:22px;color:#1a1a2e;font-weight:800;letter-spacing:-.5px;margin:0}
			.hdr-r .sub{font-size:8.5px;color:#696cff;margin:5px 0 0;letter-spacing:.5px;
			            text-transform:uppercase}
			.hdr-r .gen{font-size:8px;color:#bbb;margin:4px 0 0}

			/* ── Meta strip ── */
			.meta-strip{background:#f5f5ff;border:1px solid #e2e2f5;border-radius:6px;
			            padding:10px 14px;margin-bottom:24px}
			.meta-strip table{width:100%}
			.meta-strip td{padding:3px 12px 3px 0;font-size:9px;color:#555;white-space:nowrap}
			.meta-strip strong{color:#333}

			/* ── Stat cards ── */
			.cards{display:table;width:100%;border-collapse:separate;border-spacing:0;
			       margin-bottom:26px}
			.card{display:table-cell;border-radius:8px;padding:16px 10px;text-align:center;
			      vertical-align:middle}
			.card .n{font-size:24px;font-weight:800;line-height:1}
			.card .l{font-size:7.5px;text-transform:uppercase;letter-spacing:.5px;
			         margin-top:6px;color:#999;font-weight:600}
			.c-purple{background:#f0edff;border:1px solid #c5bbff}.c-purple .n{color:#696cff}
			.c-blue  {background:#e8f4fd;border:1px solid #90caf9}.c-blue   .n{color:#1565c0}
			.c-green {background:#e8f5e9;border:1px solid #a5d6a7}.c-green  .n{color:#2e7d32}
			.c-orange{background:#fff8e1;border:1px solid #ffcc80}.c-orange .n{color:#e65100}
			.c-red   {background:#fce4ec;border:1px solid #f48fb1}.c-red    .n{color:#c62828}
			.card-gap{display:table-cell;width:14px}

			/* ── Section heading ── */
			.sec{font-size:11.5px;font-weight:700;color:#696cff;
			     margin:28px 0 12px;padding-bottom:6px;
			     border-bottom:2px solid #e4e4ff;letter-spacing:.2px}

			/* ── Data table ── */
			table.dt{width:100%;border-collapse:collapse;font-size:9.5px}
			table.dt thead tr{background:#696cff}
			table.dt th{color:#fff;padding:10px 11px;font-size:9px;font-weight:600;
			            letter-spacing:.25px;text-align:left}
			table.dt td{padding:8px 11px;border-bottom:1px solid #eeeefc;vertical-align:middle}
			table.dt tbody tr:nth-child(even){background:#f7f7ff}
			table.dt tfoot td{background:#ededff;font-weight:700;
			                  border-top:2px solid #696cff;padding:9px 11px;font-size:10.5px}

			/* ── Badges ── */
			.b{display:inline-block;padding:3px 10px;border-radius:10px;
			   font-size:7.5px;font-weight:700;letter-spacing:.2px}
			.b-approved {background:#c8e6c9;color:#1b5e20}
			.b-submitted{background:#fff3cd;color:#856404}
			.b-rejected {background:#ffcdd2;color:#b71c1c}
			.b-draft    {background:#e0e0e0;color:#424242}

			/* ── Signature ── */
			.sig-wrap{display:table;width:100%;margin-top:40px;page-break-inside:avoid}
			.sig-l{display:table-cell;vertical-align:bottom}
			.sig-r{display:table-cell;vertical-align:bottom;text-align:right;width:270px}
			.sig-box{display:inline-block;border-top:1.5px solid #ccc;
			         padding-top:10px;min-width:230px}
			.sig-img{max-width:175px;max-height:70px;margin-bottom:6px}
			.sig-name{font-size:11.5px;font-weight:700;color:#1a1a2e}
			.sig-role{font-size:9px;color:#777;margin-top:3px}
			.sig-date{font-size:8.5px;color:#bbb;margin-top:2px}

			/* ── Footer ── */
			.foot{margin-top:24px;text-align:center;font-size:8px;color:#ccc;
			      border-top:1px solid #eee;padding-top:10px}
		</style></head><body>';

		// ── Outer padding wrapper (controls left/right/top/bottom margins) ──
		$html .= '<div style="padding:38px 52px 36px 52px;">';

		// ── Header ──
		$html .= '<div class="hdr">';
		$html .= '<div class="hdr-l">'.$logo_html.'</div>';
		$html .= '<div class="hdr-r"><h1>Timesheet Report</h1>';
		$html .= '<p class="sub">ERASMUS+ GREATER — Growing Rwanda Energy Awareness Through highER education</p>';
		$html .= '<p class="gen">Generated: '.date('F j, Y \a\t g:i A').'</p></div></div>';

		// ── Meta strip ──
		$html .= '<div class="meta-strip"><table><tr>';
		$html .= '<td><strong>Period:</strong> '.$from_label.' — '.$to_label.'</td>';
		$html .= '<td><strong>Institution:</strong> '.htmlspecialchars($partner_name).'</td>';
		$html .= '<td><strong>Status:</strong> '.$status_text.'</td>';
		$html .= '<td><strong>Records:</strong> '.count($timesheets).'</td>';
		$html .= '</tr></table></div>';

		// ── Stat cards ──
		$html .= '<table class="cards"><tr>';
		$html .= '<td class="card c-purple"><div class="n">'.count($timesheets).'</div><div class="l">Timesheets</div></td><td class="card-gap"></td>';
		$html .= '<td class="card c-blue"><div class="n">'.number_format($total_hours,2).'h</div><div class="l">Total Hours</div></td><td class="card-gap"></td>';
		$html .= '<td class="card c-green"><div class="n">'.$cnt_approved.'</div><div class="l">Approved</div></td><td class="card-gap"></td>';
		$html .= '<td class="card c-orange"><div class="n">'.$cnt_submitted.'</div><div class="l">Submitted</div></td><td class="card-gap"></td>';
		$html .= '<td class="card c-red"><div class="n">'.$cnt_rejected.'</div><div class="l">Rejected</div></td>';
		$html .= '</tr></table>';

		// ── Charts ──
		if(!empty($hours_by_partner)){
			$html .= '<div class="sec">Analytics Overview</div>';
			$boxStyle = 'border:1px solid #e0e0f5;border-radius:8px;padding:14px 12px;background:#fafafe;';
			$html .= '<div style="'.$boxStyle.'">'.$htmlBar.'</div>';
		}

		// ── Detailed table ──
		$html .= '<div class="sec">Timesheet Details</div>';
		$html .= '<table class="dt"><thead><tr>';
		$html .= '<th>#</th><th>Staff Member</th><th>Partner / Institution</th>';
		$html .= '<th>Period</th><th>Staff Category</th><th style="text-align:right">Total Hours</th>';
		$html .= '<th>Submitted</th><th>Status</th></tr></thead><tbody>';

		$i = 1;
		foreach($timesheets as $ts){
			$period    = $months[(int)$ts['month']].' '.$ts['year'];
			$submitted = !empty($ts['submitted_at']) ? date('d/m/Y', strtotime($ts['submitted_at'])) : '—';
			$bc        = 'b-'.strtolower($ts['status']);
			$html .= '<tr>';
			$html .= '<td style="color:#bbb">'.$i++.'</td>';
			$html .= '<td><strong>'.htmlspecialchars($ts['first_name'].' '.$ts['last_name']).'</strong></td>';
			$html .= '<td>'.htmlspecialchars($ts['partner_name'] ?: '—').'</td>';
			$html .= '<td>'.$period.'</td>';
			$html .= '<td>'.htmlspecialchars($ts['staff_category'] ?: '—').'</td>';
			$html .= '<td style="text-align:right;font-weight:700;color:#1976d2;">'.number_format($ts['total_hours'],2).'h</td>';
			$html .= '<td>'.$submitted.'</td>';
			$html .= '<td><span class="b '.$bc.'">'.ucfirst($ts['status']).'</span></td>';
			$html .= '</tr>';
		}
		$html .= '</tbody><tfoot><tr>';
		$html .= '<td colspan="5" style="text-align:right;color:#696cff;">GRAND TOTAL</td>';
		$html .= '<td style="text-align:right;color:#1976d2;font-size:11px;">'.number_format($total_hours,2).'h</td>';
		$html .= '<td colspan="2"></td></tr></tfoot></table>';

		// ── Hours by Institution breakdown (if multi-partner) ──
		if(count($hours_by_partner) > 1){
			$html .= '<div class="sec">Hours Breakdown by Institution</div>';
			$thStyle  = 'padding:9px 14px;text-align:left;font-size:9px;font-weight:600;letter-spacing:.2px;background:#696cff;color:#fff;border:1px solid #5a5ce8;';
			$thStyleR = $thStyle.'text-align:right;';
			$tdBase   = 'padding:8px 14px;border:1px solid #e4e4f5;vertical-align:middle;font-size:9.5px;';
			$tdR      = $tdBase.'text-align:right;';
			$html .= '<table style="width:65%;border-collapse:collapse;margin-top:6px;">';
			$html .= '<thead><tr>';
			$html .= '<th style="'.$thStyle.'">Institution</th>';
			$html .= '<th style="'.$thStyleR.'">Total Hours</th>';
			$html .= '<th style="'.$thStyleR.'">Share</th>';
			$html .= '</tr></thead><tbody>';
			$ri = 0;
			foreach($hours_by_partner as $pn => $ph){
				$pct = round($ph / max($total_hours,1) * 100, 1);
				$rowBg = ($ri++ % 2 === 0) ? '#ffffff' : '#f7f7ff';
				$html .= '<tr style="background:'.$rowBg.'">';
				$html .= '<td style="'.$tdBase.'">'.htmlspecialchars($pn).'</td>';
				$html .= '<td style="'.$tdR.'font-weight:700;color:#1565c0;">'.number_format($ph,1).' h</td>';
				$html .= '<td style="'.$tdR.'color:#696cff;">'.$pct.' %</td>';
				$html .= '</tr>';
			}
			$html .= '</tbody>';
			$tfStyle = 'padding:9px 14px;border-top:2px solid #696cff;background:#ededff;font-weight:700;font-size:10px;';
			$html .= '<tfoot><tr>';
			$html .= '<td style="'.$tfStyle.'">Grand Total</td>';
			$html .= '<td style="'.$tfStyle.'text-align:right;color:#1565c0;">'.number_format($total_hours,2).' h</td>';
			$html .= '<td style="'.$tfStyle.'text-align:right;color:#696cff;">100 %</td>';
			$html .= '</tr></tfoot></table>';
		}

		// ── Signature ──
		if($signature && !empty($signature['signature_file'])){
			$sig_path = FCPATH . 'assets/signatures/' . $signature['signature_file'];
			$sig_img  = '';
			if(file_exists($sig_path)){
				$sig_img = $this->image_data_uri($sig_path);
			}
			$html .= '<div class="sig-wrap"><div class="sig-l"></div><div class="sig-r"><div class="sig-box">';
			if($sig_img) $html .= '<img src="'.$sig_img.'" class="sig-img" alt="Signature"><br>';
			$html .= '<div class="sig-name">'.htmlspecialchars($signature['signature_name']).'</div>';
			$html .= '<div class="sig-role">'.htmlspecialchars($signature['position']).'</div>';
			if(!empty($signature['organization']))
				$html .= '<div class="sig-role">'.htmlspecialchars($signature['organization']).'</div>';
			$html .= '<div class="sig-date">Date: '.date('F j, Y').'</div>';
			$html .= '</div></div></div>';
		}

		$html .= '<div class="foot">© '.date('Y').' GREATER — Erasmus+ Programme Project 101083081'
		       . ' &nbsp;·&nbsp; Generated automatically by the File Management System</div>';

		$html .= '</div>'; // end padding wrapper
		$html .= '</body></html>';
		return $html;
	}

	private function generate_report_html($expenses, $totals, $from_date, $to_date, $partner_name, $status){
		$status_text = empty($status) ? 'All Status' : ucfirst($status);

		// Determine which signature to use
		// Priority: 1) Common approver signature from approved expenses, 2) Current user's signature
		$signature = null;

		// Check if all approved expenses have the same approver signature
		$approver_signatures = array();
		foreach($expenses as $expense){
			if($expense['status'] == 'approved' && !empty($expense['approver_signature_name'])){
				$sig_key = $expense['approver_signature_name'] . '_' . $expense['approver_signature_file'];
				if(!isset($approver_signatures[$sig_key])){
					$approver_signatures[$sig_key] = array(
						'signature_name' => $expense['approver_signature_name'],
						'position' => $expense['approver_signature_position'],
						'organization' => $expense['approver_signature_organization'],
						'signature_file' => $expense['approver_signature_file']
					);
				}
			}
		}

		// If there's exactly one unique approver signature, use it
		if(count($approver_signatures) == 1){
			$signature = reset($approver_signatures);
		} else {
			// Otherwise, use current user's signature
			$user_id = $this->session->userdata('fms_user_id');
			$signature = $this->fmsm_enhanced->get_signature_by_user_id($user_id);
		}

		$logo_html = $this->get_pdf_logo_html('52px');

		$html = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Expense Report</title>';
		$html .= '<style>
			body{font-family:"Segoe UI",Tahoma,Geneva,Verdana,sans-serif;font-size:10px;color:#333}
			.pdf-logo-bar{display:table;width:100%;border-bottom:3px solid #696cff;padding-bottom:10px;margin-bottom:18px;}
			.pdf-logo-bar-left{display:table-cell;vertical-align:middle;width:180px;}
			.pdf-logo-bar-right{display:table-cell;vertical-align:middle;text-align:right;}
			.pdf-logo-bar-right h2{font-size:16px;color:#333;margin:0;font-weight:700;}
			.pdf-logo-bar-right p{font-size:9px;color:#696cff;margin:2px 0 0 0;letter-spacing:.5px;}
			.info{margin-bottom:15px}.info table{width:100%}.info td{padding:3px 6px}
			table.expenses{width:100%;border-collapse:collapse;margin-top:10px}
			table.expenses th{background:#696cff;color:white;padding:7px 6px;text-align:left;font-size:9px}
			table.expenses td{border:1px solid #ddd;padding:5px 6px;font-size:9px}
			table.expenses tr:nth-child(even){background:#f5f5f5}
			.summary{margin-top:20px;padding:12px 15px;background:#f0f4ff;border-left:4px solid #696cff;border-radius:4px;}
			.summary h3{margin:0 0 10px 0;font-size:12px;color:#696cff;}
			.signature-section{margin-top:40px;page-break-inside:avoid}
			.signature-image{max-width:200px;max-height:80px;margin:15px 0}
			.footer{margin-top:30px;text-align:center;font-size:8px;color:#999;border-top:1px solid #eee;padding-top:10px;}
		</style>';
		$html .= '</head><body>';
		$html .= '<div class="pdf-logo-bar">';
		$html .= '<div class="pdf-logo-bar-left">'.$logo_html.'</div>';
		$html .= '<div class="pdf-logo-bar-right"><h2>Expense Report</h2><p>ERASMUS+ GREATER — Growing Rwanda Energy Awareness Through highER education</p></div>';
		$html .= '</div>';
		$html .= '<div class="info"><table><tr><td><strong>Report Period:</strong> '.date('F j, Y',strtotime($from_date)).' to '.date('F j, Y',strtotime($to_date)).'</td>';
		$html .= '<td><strong>Institution:</strong> '.htmlspecialchars($partner_name).'</td></tr><tr><td><strong>Status Filter:</strong> '.$status_text.'</td>';
		$html .= '<td><strong>Generated:</strong> '.date('F j, Y g:i A').'</td></tr></table></div>';
		$html .= '<table class="expenses"><thead><tr><th>#</th><th>Date</th><th>Partner</th><th>Description</th><th>Category</th>';
		$html .= '<th>Work Package</th><th>Amount (RWF/EUR/USD)</th><th>EUR Equiv.</th><th>Currency</th><th>Status</th></tr></thead><tbody>';

		$counter = 1;
		foreach($expenses as $expense){
			$status_badge = $expense['status'] == 'approved' ? 'Approved' : ($expense['status'] == 'rejected' ? 'Rejected' : 'Pending');
			$cur = strtoupper($expense['Currency']);

			// EUR equivalent cell
			if($cur === 'RWF' && !empty($expense['forex_rate']) && $expense['forex_rate'] > 0){
				$eur_equiv = $expense['Amount'] / $expense['forex_rate'];
				$eur_cell  = '<span style="color:#2e7d32;font-weight:600;">'.number_format($eur_equiv,2).' EUR</span>'
				           . '<br><span style="font-size:8px;color:#888;">'.number_format($expense['forex_rate'],2).' RWF=1€</span>';
			} elseif($cur === 'EUR'){
				$eur_cell = '<span style="color:#2e7d32;font-weight:600;">'.number_format($expense['Amount'],2).' EUR</span>';
			} else {
				$eur_cell = '<span style="color:#aaa;">—</span>';
			}

			$html .= '<tr><td>'.$counter++.'</td><td>'.date('d/m/Y',strtotime($expense['Date'])).'</td><td>'.htmlspecialchars($expense['Partner']).'</td>';
			$html .= '<td>'.htmlspecialchars($expense['ShortDescription']).'</td><td>'.htmlspecialchars($expense['Category']).'</td>';
			$html .= '<td>'.htmlspecialchars($expense['WorkPackage']).'</td>';
			$html .= '<td style="text-align:right;font-weight:600;">'.number_format($expense['Amount'],2).'</td>';
			$html .= '<td style="text-align:right;">'.$eur_cell.'</td>';
			$html .= '<td>'.$cur.'</td><td>'.$status_badge.'</td></tr>';
		}

		$html .= '</tbody></table>';

		// Summary section
		$html .= '<div class="summary"><h3>Summary</h3>';
		$html .= '<table style="width:100%;border-collapse:collapse;">';
		$html .= '<tr><td style="padding:4px 0;"><strong>Total Expenses:</strong></td><td>'.$totals['count'].' records</td></tr>';

		if($totals['RWF'] > 0){
			$html .= '<tr><td style="padding:4px 0;"><strong>Total Amount (RWF):</strong></td>';
			$html .= '<td><span style="font-size:12px;">'.number_format($totals['RWF'],2).' RWF</span>';
			if($totals['RWF_in_EUR'] > 0){
				$html .= ' &nbsp;=&nbsp; <span style="color:#2e7d32;font-size:13px;font-weight:bold;">'.number_format($totals['RWF_in_EUR'],2).' EUR</span>';
				if($totals['rwf_no_rate'] > 0){
					$html .= ' <span style="color:#c62828;font-size:8px;">('.$totals['rwf_no_rate'].' row(s) excluded — no rate found)</span>';
				}
			}
			$html .= '</td></tr>';
		}

		if($totals['EUR'] > 0){
			$combined_eur = $totals['EUR'] + $totals['RWF_in_EUR'];
			$html .= '<tr><td style="padding:4px 0;"><strong>Total Amount (EUR):</strong></td>';
			$html .= '<td><span style="font-size:12px;">'.number_format($totals['EUR'],2).' EUR</span></td></tr>';
			if($totals['RWF'] > 0){
				$html .= '<tr><td style="padding:4px 0;"><strong>Grand Total (EUR incl. converted RWF):</strong></td>';
				$html .= '<td><span style="color:#1a237e;font-size:14px;font-weight:bold;">'.number_format($combined_eur,2).' EUR</span></td></tr>';
			}
		}

		if($totals['USD'] > 0){
			$html .= '<tr><td style="padding:4px 0;"><strong>Total Amount (USD):</strong></td>';
			$html .= '<td>'.number_format($totals['USD'],2).' USD</td></tr>';
		}

		$html .= '</table></div>';

		// Add signature section if configured
		if($signature && isset($signature['signature_file'])){
			$signature_path = FCPATH . 'assets/signatures/' . $signature['signature_file'];

			// Convert image to base64 for embedding in PDF
			$signature_image = '';
			if(file_exists($signature_path)){
				$signature_image = $this->image_data_uri($signature_path);
			}

			$html .= '<div class="signature-section">';
			$html .= '<h5 style="font-size:12px;font-weight:600;margin-bottom:10px;">Approved By:</h5>';

			// Add signature image if available
			if(!empty($signature_image)){
				$html .= '<img src="'.$signature_image.'" class="signature-image" alt="Signature" />';
			}

			$html .= '<p style="margin:5px 0;font-size:11px;"><strong>Name:</strong> '.htmlspecialchars($signature['signature_name']).'</p>';
			$html .= '<p style="margin:5px 0;font-size:11px;"><strong>Position:</strong> '.htmlspecialchars($signature['position']).'</p>';

			if(!empty($signature['organization'])){
				$html .= '<p style="margin:5px 0;font-size:11px;"><strong>Organization:</strong> '.htmlspecialchars($signature['organization']).'</p>';
			}

			$html .= '<p style="margin:5px 0;font-size:11px;"><strong>Date Signed:</strong> '.date('F j, Y').'</p>';
			$html .= '</div>';
		}

		$html .= '<div class="footer"><p>© '.date('Y').' GREATER - Erasmus+ Programme Project 101083081</p>';
		$html .= '<p>This report was generated automatically by the File Management System</p></div></body></html>';

		return $html;
	}

	public function users() {
		// Only admins and coordinators can view users
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: You do not have permission to view users.', 403);
		}

		$this->data['title'] = "FMS - Users & Staff";

		// Get users and staff based on role
		if($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin()){
			$this->data['users'] = $this->fmsm_enhanced->get_all_users();
			$this->data['staff'] = $this->fmsm_enhanced->get_all_staff();
		} else {
			// Coordinators see only their institution's data
			$partner_id = $this->session->userdata('fms_partner_id');
			$this->data['users'] = $this->fmsm_enhanced->get_all_users($partner_id);
			$this->data['staff'] = $this->fmsm_enhanced->get_all_staff($partner_id);
		}

		$this->load->view('pages/users', $this->data);
	}

	// ==================== PEOPLE: one form for users and staff ====================
	// New User and New Staff Member both create a staff record with its login
	// account, and the edit pages show the same personal and institution fields,
	// so all four use one form (pages/personform) and the rules below.

	private static $ROLE_NAMES = array(1 => 'Super Admin', 2 => 'Admin', 3 => 'Institution Coordinator', 4 => 'Member');

	private function require_people_manager($what){
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: You do not have permission to ' . $what . '.', 403);
		}
	}

	/** Roles the signed-in user may give: Super Admins any, Admins any but Super Admin, coordinators only Member */
	private function can_assign_role($role_id){
		$role_id = (int)$role_id;
		if($this->auth_manager->is_super_admin()){
			return isset(self::$ROLE_NAMES[$role_id]);
		}
		if($this->auth_manager->is_admin()){
			return $role_id >= 2 && $role_id <= 4;
		}
		return $this->auth_manager->is_coordinator() && $role_id === 4;
	}

	/**
	 * Whether the signed-in user may edit this person. Super Admins: everyone.
	 * Admins: everyone but Super Admins. Coordinators: Members and people without a
	 * login account at their own partner. Everyone: themselves.
	 */
	private function can_manage_person($partner_id, $role_id, $user_id){
		if($this->auth_manager->is_super_admin()){
			return TRUE;
		}
		if($user_id && (int)$user_id === (int)$this->session->userdata('fms_user_id')){
			return TRUE;
		}
		if($this->auth_manager->is_admin()){
			return (int)$role_id !== 1;
		}
		return $this->auth_manager->is_coordinator()
			&& (int)$partner_id === (int)$this->session->userdata('fms_partner_id')
			&& ($role_id === NULL || (int)$role_id === 4);
	}

	private function show_person_form($mode, $person = array(), $error = NULL){
		$titles = array('new_user' => 'FMS - New User', 'new_staff' => 'FMS - New Staff Member', 'edit_user' => 'FMS - Edit User', 'edit_staff' => 'FMS - Edit Staff Member');
		$this->data['title']            = $titles[$mode];
		$this->data['mode']             = $mode;
		$this->data['person']           = $person;
		$this->data['form_error']       = $error;
		$this->data['titles_supported'] = $this->fmsm_enhanced->staff_title_supported();
		$this->data['roles'] = array_values(array_filter($this->fmsm_enhanced->get_all_roles(), function($role){
			return $this->can_assign_role($role['role_id']);
		}));
		$this->data['partners'] = ($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin())
			? $this->fmsm_enhanced->get_all_partners() : array();
		$this->load->view('pages/personform', $this->data);
	}

	/** Validation for the shared form. $statuses NULL: no role or status (people editing themselves). */
	private function person_rules($with_role, $statuses){
		$v = $this->form_validation;
		$v->set_rules('title', 'Title', 'trim|max_length[50]');
		$v->set_rules('first_name', 'First Name', 'required|trim|max_length[100]');
		$v->set_rules('last_name', 'Last Name', 'required|trim|max_length[100]');
		$v->set_rules('email', 'Email Address', 'required|trim|valid_email|max_length[255]');
		$v->set_rules('phone', 'Phone Number', 'trim|max_length[50]');
		$v->set_rules('department', 'Department', 'trim|max_length[100]');
		if($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin()){
			$v->set_rules('partner_id', 'Partner/Institution', 'required|is_natural_no_zero');
		}
		if($with_role){
			$v->set_rules('role_id', 'Role', 'required|is_natural_no_zero');
		}
		if($statuses){
			$v->set_rules('status', 'Status', 'required|in_list[' . implode(',', $statuses) . ']');
		}
	}

	/**
	 * Staff fields from the shared form; coordinators always keep their own partner.
	 * Position, GREATER role, employee number and hire date are no longer asked for:
	 * the user role says what someone does. Values already stored are left alone.
	 */
	private function person_staff_data(){
		$post = function($field){
			$value = trim(preg_replace('/\s+/u', ' ', (string)$this->input->post($field)));
			return $value === '' ? NULL : $value;
		};
		$data = array(
			'first_name'      => $post('first_name'),
			'last_name'       => $post('last_name'),
			'email'           => $post('email'),
			'phone'           => $post('phone'),
			'department'      => $post('department'),
			'partner_id'      => ($this->auth_manager->is_super_admin() || $this->auth_manager->is_admin())
				? (int)$this->input->post('partner_id') : (int)$this->session->userdata('fms_partner_id'),
		);
		if($this->fmsm_enhanced->staff_title_supported()){
			$data['title'] = $post('title');
		}
		return $data;
	}

	/** "Prof. Dr.-Ing. Jane Doe" */
	private function person_name($person){
		$title = isset($person['title']) ? $person['title'] : '';
		return trim(preg_replace('/\s+/u', ' ', $title . ' ' . $person['first_name'] . ' ' . $person['last_name']));
	}

	private function temporary_password(){
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789@#!';
		$pass  = '';
		for($i = 0; $i < 10; $i++){
			$pass .= $chars[random_int(0, strlen($chars) - 1)];
		}
		return $pass;
	}

	/** New User and New Staff Member: a staff record and its login account, saved together */
	private function create_person($mode){
		$this->require_people_manager('create users');
		$this->person_rules(TRUE, array('active', 'inactive'));
		if($this->form_validation->run() === FALSE){
			return $this->show_person_form($mode);
		}

		$role_id = (int)$this->input->post('role_id');
		$staff   = $this->person_staff_data();
		$error   = NULL;
		if(!$this->can_assign_role($role_id)){
			$error = 'You cannot give that role.';
		} elseif(!$staff['partner_id'] || !$this->fmsm_enhanced->get_partner_by_id($staff['partner_id'])){
			$error = 'Please choose a partner institution.';
		} elseif($this->fmsm_enhanced->email_in_use($staff['email'])){
			$error = 'This email address is already used by someone else.';
		}
		if($error){
			return $this->show_person_form($mode, array(), $error);
		}

		$status          = $this->input->post('status');
		$staff['status'] = $status;
		$tmp_pass        = $this->temporary_password();
		$user_id = $this->fmsm_enhanced->create_user(array(
			'email'                 => $staff['email'],
			'password'              => sha1($tmp_pass),
			'role_id'               => $role_id,
			'status'                => $status,
			'force_password_change' => 1,
		), $staff);
		if(!$user_id){
			return $this->show_person_form($mode, array(), 'The account could not be created. Please try again.');
		}

		$name = $this->person_name($staff);
		if($this->fms_mailer->account_created($staff['email'], $name, $tmp_pass, self::$ROLE_NAMES[$role_id])){
			$this->session->set_flashdata('success', 'Account created for ' . htmlspecialchars($name) . '. A temporary password has been emailed to ' . htmlspecialchars($staff['email']) . '.');
		} else {
			$this->session->set_flashdata('success', 'Account created for ' . htmlspecialchars($name) . '. Temporary password: <strong>' . htmlspecialchars($tmp_pass) . '</strong>. The welcome email could not be sent, please share it with ' . htmlspecialchars($staff['email']) . ' yourself.');
		}
		redirect('users');
	}

	public function newUser(){
		$this->require_people_manager('create users');
		$this->show_person_form('new_user');
	}

	public function saveUser(){
		$this->create_person('new_user');
	}

	public function editUser($user_id){
		$this->require_people_manager('edit users');
		$person = $this->fmsm_enhanced->get_user_by_id($user_id);
		if(!$person){
			show_error('User not found.', 404);
		}
		if(!$this->can_manage_person($person['partner_id'], $person['role_id'], $person['user_id'])){
			show_error('Access Denied: You cannot edit this user.', 403);
		}
		$this->refuse_deliverable_viewer_edit($person);
		$this->show_person_form('edit_user', $person);
	}

	public function updateUser($user_id){
		$this->require_people_manager('update users');
		$person = $this->fmsm_enhanced->get_user_by_id($user_id);
		if(!$person){
			show_error('User not found.', 404);
		}
		if(!$this->can_manage_person($person['partner_id'], $person['role_id'], $person['user_id'])){
			show_error('Access Denied: You cannot edit this user.', 403);
		}
		$this->refuse_deliverable_viewer_edit($person);

		// Nobody changes their own role or account status
		$self = (int)$person['user_id'] === (int)$this->session->userdata('fms_user_id');
		$this->person_rules(!$self, $self ? NULL : array('active', 'inactive', 'suspended'));
		$this->form_validation->set_rules('password', 'New Password', 'min_length[6]');
		if($this->form_validation->run() === FALSE){
			return $this->show_person_form('edit_user', $person);
		}

		$staff   = $this->person_staff_data();
		$role_id = $self ? (int)$person['role_id'] : (int)$this->input->post('role_id');
		$error   = NULL;
		if($role_id !== (int)$person['role_id'] && !$this->can_assign_role($role_id)){
			$error = 'You cannot give that role.';
		} elseif(!$staff['partner_id'] || !$this->fmsm_enhanced->get_partner_by_id($staff['partner_id'])){
			$error = 'Please choose a partner institution.';
		} elseif($this->fmsm_enhanced->email_in_use($staff['email'], $person['staff_id'])){
			$error = 'This email address is already used by someone else.';
		}
		if($error){
			return $this->show_person_form('edit_user', $person, $error);
		}

		$status = $self ? $person['status'] : $this->input->post('status');
		$staff['status'] = $status === 'active' ? 'active' : 'inactive';   // staff records know only active and inactive
		$account = array('email' => $staff['email'], 'role_id' => $role_id, 'status' => $status);
		$password = (string)$this->input->post('password');
		if($password !== ''){
			$account['password'] = sha1($password);
		}

		$this->db->trans_start();
		$this->fmsm_enhanced->update_staff($person['staff_id'], $staff);
		$this->fmsm_enhanced->update_user($person['user_id'], $account);
		$this->db->trans_complete();
		if(!$this->db->trans_status()){
			return $this->show_person_form('edit_user', $person, 'The changes could not be saved. Please try again.');
		}

		$this->session->set_flashdata('success', htmlspecialchars($this->person_name($staff)) . ' updated.');
		redirect('users');
	}

	public function deleteUser($user_id){
		// Only super admin can delete users
		if(!$this->auth_manager->is_super_admin()){
			show_error('Access Denied: Only Super Admin can delete users.', 403);
		}

		// Prevent self-deletion
		if($user_id == $this->session->userdata('fms_user_id')){
			$this->session->set_flashdata('error', 'You cannot delete your own account.');
			redirect('users');
			return;
		}

		if($this->fmsm_enhanced->delete_user($user_id)){
			$this->session->set_flashdata('success', 'User deleted successfully.');
		} else {
			$this->session->set_flashdata('error', 'Failed to delete user.');
		}

		redirect('users');
	}

	// ==================== STAFF MANAGEMENT METHODS ====================

	public function newStaff(){
		$this->require_people_manager('create staff');
		$this->show_person_form('new_staff');
	}

	public function saveStaff(){
		$this->create_person('new_staff');
	}

	public function editStaff($staff_id){
		$this->require_people_manager('edit staff');
		$person = $this->fmsm_enhanced->get_staff_by_id($staff_id);
		if(empty($person)){
			show_404();
		}
		$account = $this->fmsm_enhanced->get_user_by_staff_id($staff_id);
		if(!$this->can_manage_person($person['partner_id'], $account ? $account['role_id'] : NULL, $account ? $account['user_id'] : NULL)){
			show_error('Access Denied: You cannot edit this staff member.', 403);
		}
		$person['account'] = $account;
		$this->show_person_form('edit_staff', $person);
	}

	public function updateStaff($staff_id){
		$this->require_people_manager('update staff');
		$person = $this->fmsm_enhanced->get_staff_by_id($staff_id);
		if(empty($person)){
			show_404();
		}
		$account = $this->fmsm_enhanced->get_user_by_staff_id($staff_id);
		if(!$this->can_manage_person($person['partner_id'], $account ? $account['role_id'] : NULL, $account ? $account['user_id'] : NULL)){
			show_error('Access Denied: You cannot edit this staff member.', 403);
		}
		$person['account'] = $account;

		$self = $account && (int)$account['user_id'] === (int)$this->session->userdata('fms_user_id');
		$this->person_rules(FALSE, $self ? NULL : array('active', 'inactive'));
		if($this->form_validation->run() === FALSE){
			return $this->show_person_form('edit_staff', $person);
		}

		$staff = $this->person_staff_data();
		$error = NULL;
		if(!$staff['partner_id'] || !$this->fmsm_enhanced->get_partner_by_id($staff['partner_id'])){
			$error = 'Please choose a partner institution.';
		} elseif($this->fmsm_enhanced->email_in_use($staff['email'], $staff_id)){
			$error = 'This email address is already used by someone else.';
		}
		if($error){
			return $this->show_person_form('edit_staff', $person, $error);
		}
		$staff['status'] = $self ? $person['status'] : $this->input->post('status');

		// The login email follows the staff email, so the two never drift apart
		$this->db->trans_start();
		$this->fmsm_enhanced->update_staff($staff_id, $staff);
		if($account && strcasecmp($account['email'], $staff['email']) !== 0){
			$this->fmsm_enhanced->update_user($account['user_id'], array('email' => $staff['email']));
		}
		$this->db->trans_complete();
		if(!$this->db->trans_status()){
			return $this->show_person_form('edit_staff', $person, 'The changes could not be saved. Please try again.');
		}

		$this->session->set_flashdata('success', htmlspecialchars($this->person_name($staff)) . ' updated.');
		redirect('users');
	}

	public function deleteStaff($staff_id){
		// Only super admin and admin can delete staff
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_admin()){
			show_error('Access Denied: Only Super Admin and Admin can delete staff.', 403);
		}

		if($this->fmsm_enhanced->delete_staff($staff_id)){
			$this->session->set_flashdata('success', 'Staff member deleted successfully.');
		} else {
			$this->session->set_flashdata('error', 'Failed to delete staff member.');
		}

		redirect('users');
	}

	// ==================== END STAFF MANAGEMENT METHODS ====================

	function generateUID() {
		// Generate a unique 5-digit ID
		$uniqueId = mt_rand(10000, 99999);
		
		return $uniqueId;
	}
	

	public function upload_picture(){
		$this->data["title"] = "STCard - Upload Picture";
		$this->data["regno"] = $this->uri->segment(3);
		$this->load->view('pages/upload_picture', $this->data);
	}

	public function picture_uploading(){
		$config = array(
			'upload_path' => FCPATH."assets/images/profile/",
			'allowed_types' => "jpg",
			'overwrite' => TRUE,
			'file_name' => $this->input->post("picture")
		);
		$this->load->library('upload', $config);
		if($this->upload->do_upload()) {
			$data = $this->upload->data();
			$this->phpAlert("Success!\\n\\nPicture have been uploaded successfully for ". $this->input->post("picture"));
			redirect('card/students', 'refresh');
		}
		else {
			$error = $this->upload->display_errors();
			$this->phpAlert("Error!\\n\\nPicture have been failed to upload for ". $this->input->post("picture")."\\n\\n".$error);
			redirect('card/students', 'refresh');
		}
	}


	public function phpAlert($msg){
		echo '<script type="text/javascript">alert("' . $msg . '")</script>';
	}


	function numberTowords($num)
	{

		$ones = array(
			0 =>"ZERO",
			1 => "ONE",
			2 => "TWO",
			3 => "THREE",
			4 => "FOUR",
			5 => "FIVE",
			6 => "SIX",
			7 => "SEVEN",
			8 => "EIGHT",
			9 => "NINE",
			10 => "TEN",
			11 => "ELEVEN",
			12 => "TWELVE",
			13 => "THIRTEEN",
			14 => "FOURTEEN",
			15 => "FIFTEEN",
			16 => "SIXTEEN",
			17 => "SEVENTEEN",
			18 => "EIGHTEEN",
			19 => "NINETEEN",
			"014" => "FOURTEEN"
		);
		$tens = array(
			0 => "ZERO",
			1 => "TEN",
			2 => "TWENTY",
			3 => "THIRTY",
			4 => "FORTY",
			5 => "FIFTY",
			6 => "SIXTY",
			7 => "SEVENTY",
			8 => "EIGHTY",
			9 => "NINETY"
		);
		$hundreds = array(
			"HUNDRED",
			"THOUSAND",
			"MILLION",
			"BILLION",
			"TRILLION",
			"QUARDRILLION"
		); /*limit t quadrillion */
		$num = number_format($num,2,".",",");
		$num_arr = explode(".",$num);
		$wholenum = $num_arr[0];
		$decnum = $num_arr[1];
		$whole_arr = array_reverse(explode(",",$wholenum));
		krsort($whole_arr,1);
		$rettxt = "";
		foreach($whole_arr as $key => $i){

			while(substr($i,0,1)=="0")
				$i=substr($i,1,5);
			if($i < 20){
				/* echo "getting:".$i; */
				$rettxt .= $ones[$i];
			}elseif($i < 100){
				if(substr($i,0,1)!="0")  $rettxt .= $tens[substr($i,0,1)];
				if(substr($i,1,1)!="0") $rettxt .= " ".$ones[substr($i,1,1)];
			}else{
				if(substr($i,0,1)!="0") $rettxt .= $ones[substr($i,0,1)]." ".$hundreds[0];
				if(substr($i,1,1)!="0")$rettxt .= " ".$tens[substr($i,1,1)];
				if(substr($i,2,1)!="0")$rettxt .= " ".$ones[substr($i,2,1)];
			}
			if($key > 0){
				$rettxt .= " ".$hundreds[$key]." ";
			}
		}
		if($decnum > 0){
			$rettxt .= " and ";
			if($decnum < 20){
				$rettxt .= $ones[$decnum];
			}elseif($decnum < 100){
				$rettxt .= $tens[substr($decnum,0,1)];
				$rettxt .= " ".$ones[substr($decnum,1,1)];
			}
		}
		return $rettxt;
	}

	// ==================== MONTHLY FINANCIAL REPORTS ====================

	/**
	 * List all monthly financial reports
	 * Access: Coordinators (own partner), Admins (all partners)
	 */
	public function monthlyReports() {
		// Check access
		if(!$this->auth_manager->is_super_admin() &&
		   !$this->auth_manager->is_admin() &&
		   !$this->auth_manager->is_coordinator()) {
			show_error('Access Denied', 403);
		}

		// Get partner ID
		if($this->auth_manager->is_coordinator()) {
			$partner_id = $this->session->userdata('fms_partner_id');
		} else {
			$partner_id = $this->input->get('partner_id');
		}

		// Get filters
		$status = $this->input->get('status');
		$year = $this->input->get('year');
		$month = $this->input->get('month');

		// Get reports
		if($partner_id) {
			$reports = $this->fmsm_enhanced->get_partner_monthly_reports($partner_id, $status);
		} else {
			$reports = array();
		}

		// Filter by year and month if specified
		if($year || $month) {
			$reports = array_filter($reports, function($report) use ($year, $month) {
				if($year && $report['report_year'] != $year) return false;
				if($month && $report['report_month'] != $month) return false;
				return true;
			});
		}

		$this->data['reports'] = $reports;
		$this->data['partner_id'] = $partner_id;
		$this->data['selected_status'] = $status;
		$this->data['selected_year'] = $year;
		$this->data['selected_month'] = $month;
		$this->data['title'] = 'Monthly Financial Reports';
		$this->data['page'] = 'monthly_reports';
		$this->load->view('pages/monthly_reports', $this->data);
	}

	/**
	 * View monthly report details
	 * Access: Coordinators (own partner), Admins (all partners)
	 */
	public function viewMonthlyReport($report_id) {
		$report = $this->fmsm_enhanced->get_monthly_report($report_id);

		if(!$report) {
			show_error('Report not found', 404);
		}

		// Check access
		if(!$this->can_access_report($report)) {
			show_error('Access Denied', 403);
		}

		// Get partner info
		$partner = $this->db->select('name')->where('partner_id', $report['partner_id'])->get('partners')->row_array();

		// Get user info for created_by, submitted_by, approved_by
		$created_by = $this->db->select('s.first_name, s.last_name, u.email')
			->from('users u')
			->join('staff s', 's.staff_id = u.staff_id', 'left')
			->where('u.user_id', $report['created_by'])
			->get()
			->row_array();
		$submitted_by = null;
		$approved_by = null;

		if($report['submitted_by']) {
			$submitted_by = $this->db->select('s.first_name, s.last_name, u.email')
				->from('users u')
				->join('staff s', 's.staff_id = u.staff_id', 'left')
				->where('u.user_id', $report['submitted_by'])
				->get()
				->row_array();
		}
		if($report['approved_by']) {
			$approved_by = $this->db->select('s.first_name, s.last_name, u.email')
				->from('users u')
				->join('staff s', 's.staff_id = u.staff_id', 'left')
				->where('u.user_id', $report['approved_by'])
				->get()
				->row_array();
		}

		$this->data['report'] = $report;
		$this->data['partner'] = $partner;
		$this->data['created_by'] = $created_by;
		$this->data['submitted_by'] = $submitted_by;
		$this->data['approved_by'] = $approved_by;
		$this->data['title'] = 'Financial Report - ' . $report['report_name'];
		$this->data['page'] = 'monthly_report_detail';
		$this->load->view('pages/monthly_report_detail', $this->data);
	}

	/**
	 * Generate monthly report for specified month/year
	 * Access: Coordinators, Admins
	 */
	public function generateMonthlyReport($partner_id = null, $year = null, $month = null) {
		// Check access
		if(!$this->auth_manager->is_coordinator() &&
		   !$this->auth_manager->is_admin() &&
		   !$this->auth_manager->is_super_admin()) {
			show_error('Access Denied', 403);
		}

		// Get from POST if not in URL
		if($this->input->post()) {
			$partner_id = $this->input->post('partner_id');
			$year = $this->input->post('year');
			$month = $this->input->post('month');
		}

		// Validate inputs
		if(!$partner_id || !$year || !$month) {
			$this->session->set_flashdata('error', 'Partner, year, and month are required');
			redirect('monthlyReports');
		}

		// Check coordinator access
		if($this->auth_manager->is_coordinator()) {
			$user_partner = $this->session->userdata('fms_partner_id');
			if($partner_id != $user_partner) {
				show_error('Access Denied', 403);
			}
		}

		// Create report
		$report_id = $this->fmsm_enhanced->create_monthly_report(
			$partner_id,
			$year,
			$month,
			$this->session->userdata('fms_user_id')
		);

		if($report_id) {
			$this->session->set_flashdata('success', 'Monthly report generated successfully');
			redirect('viewMonthlyReport/' . $report_id);
		} else {
			$this->session->set_flashdata('error', 'No approved expenses found for this month/partner');
			redirect('monthlyReports');
		}
	}

	/**
	 * Submit monthly report for approval
	 * Access: Coordinators (own reports), Admins
	 */
	public function submitMonthlyReport($report_id) {
		// Check access
		if(!$this->auth_manager->is_coordinator() &&
		   !$this->auth_manager->is_admin() &&
		   !$this->auth_manager->is_super_admin()) {
			show_error('Access Denied', 403);
		}

		$report = $this->fmsm_enhanced->get_monthly_report($report_id);
		if(!$report) {
			show_error('Report not found', 404);
		}

		// Check coordinator access
		if($this->auth_manager->is_coordinator()) {
			$user_partner = $this->session->userdata('fms_partner_id');
			if($report['partner_id'] != $user_partner) {
				show_error('Access Denied', 403);
			}
		}

		// Check report is in draft status
		if($report['status'] != 'draft' && $report['status'] != 'rejected') {
			$this->session->set_flashdata('error', 'Only draft or rejected reports can be submitted');
			redirect('viewMonthlyReport/' . $report_id);
		}

		// Submit report
		$this->fmsm_enhanced->submit_monthly_report(
			$report_id,
			$this->session->userdata('fms_user_id')
		);

		// Notify admins
		$submitter = $this->fmsm_enhanced->get_user_by_id($this->session->userdata('fms_user_id'));
		$submitter_name = $submitter ? trim(($submitter['first_name'] ?? '') . ' ' . ($submitter['last_name'] ?? '')) : 'Coordinator';
		$fresh_report = $this->fmsm_enhanced->get_monthly_report($report_id);
		$admin_emails = $this->fmsm_enhanced->get_admin_emails();
		if($fresh_report) $this->fms_mailer->monthly_report_submitted($fresh_report, $submitter_name, $admin_emails);

		$this->session->set_flashdata('success', 'Report submitted for approval');
		redirect('viewMonthlyReport/' . $report_id);
	}

	/**
	 * Approve monthly report (Admin only)
	 * Access: Admins
	 */
	public function approveMonthlyReport($report_id) {
		// Check admin access
		if(!$this->auth_manager->is_admin() &&
		   !$this->auth_manager->is_super_admin()) {
			show_error('Access Denied', 403);
		}

		$report = $this->fmsm_enhanced->get_monthly_report($report_id);
		if(!$report) {
			show_error('Report not found', 404);
		}

		// Check report is submitted
		if($report['status'] != 'submitted') {
			$this->session->set_flashdata('error', 'Only submitted reports can be approved');
			redirect('viewMonthlyReport/' . $report_id);
		}

		$notes = $this->input->post('notes', true);

		// Approve report
		$this->fmsm_enhanced->approve_monthly_report(
			$report_id,
			$this->session->userdata('fms_user_id'),
			$notes
		);

		// Notify coordinator
		$fresh_report = $this->fmsm_enhanced->get_monthly_report($report_id);
		if($fresh_report && !empty($fresh_report['partner_id'])){
			$coord_emails = $this->fmsm_enhanced->get_coordinator_emails($fresh_report['partner_id']);
			foreach($coord_emails as $cemail){
				$coord = $this->fmsm_enhanced->get_user_by_email($cemail);
				$cname = $coord ? trim(($coord['first_name'] ?? '') . ' ' . ($coord['last_name'] ?? '')) : '';
				$this->fms_mailer->monthly_report_approved($fresh_report, $cemail, $cname);
			}
		}
		$this->session->set_flashdata('success', 'Report approved successfully');
		redirect('viewMonthlyReport/' . $report_id);
	}

	/**
	 * Reject monthly report (Admin only)
	 * Access: Admins
	 */
	public function rejectMonthlyReport($report_id) {
		// Check admin access
		if(!$this->auth_manager->is_admin() &&
		   !$this->auth_manager->is_super_admin()) {
			show_error('Access Denied', 403);
		}

		$report = $this->fmsm_enhanced->get_monthly_report($report_id);
		if(!$report) {
			show_error('Report not found', 404);
		}

		// Check report is submitted
		if($report['status'] != 'submitted') {
			$this->session->set_flashdata('error', 'Only submitted reports can be rejected');
			redirect('viewMonthlyReport/' . $report_id);
		}

		$rejection_comments = $this->input->post('rejection_comments', true);

		if(!$rejection_comments) {
			$this->session->set_flashdata('error', 'Rejection comments are required');
			redirect('viewMonthlyReport/' . $report_id);
		}

		// Reject report
		$this->fmsm_enhanced->reject_monthly_report($report_id, $rejection_comments);

		// Notify coordinator
		$fresh_report = $this->fmsm_enhanced->get_monthly_report($report_id);
		if($fresh_report && !empty($fresh_report['partner_id'])){
			$coord_emails = $this->fmsm_enhanced->get_coordinator_emails($fresh_report['partner_id']);
			foreach($coord_emails as $cemail){
				$coord = $this->fmsm_enhanced->get_user_by_email($cemail);
				$cname = $coord ? trim(($coord['first_name'] ?? '') . ' ' . ($coord['last_name'] ?? '')) : '';
				$this->fms_mailer->monthly_report_rejected($fresh_report, $cemail, $cname, $rejection_comments);
			}
		}
		$this->session->set_flashdata('success', 'Report rejected. User can edit and resubmit');
		redirect('viewMonthlyReport/' . $report_id);
	}

	/**
	 * Helper method: Check if user can access this report
	 */
	private function can_access_report($report) {
		if($this->auth_manager->is_admin() || $this->auth_manager->is_super_admin()) {
			return true;
		}

		if($this->auth_manager->is_coordinator()) {
			$user_partner = $this->session->userdata('fms_partner_id');
			return $report['partner_id'] == $user_partner;
		}

		return false;
	}

	// ==================== END MONTHLY FINANCIAL REPORTS ====================

	// ==================== REPORT SIGNATURES ====================

	/**
	 * The old Report Signatures page. Each user has one signature, managed on
	 * the Settings page (with the name, position and organization printed
	 * under it), so old links and bookmarks go there.
	 */
	public function reportSignatures(){
		redirect('settings#signature');
	}

	// ==================== END REPORT SIGNATURES ====================

	// ============================================================
	// PROTECTED FILES – expense receipts, generated reports, signatures
	// Their folders are closed to the web; these actions check who is asking.
	// ============================================================

	/**
	 * Send a stored file. PDFs and images open in the browser, anything else downloads.
	 */
	private function send_private_file($path, $download_name){
		if(!is_file($path)){
			show_error('File not found on server.', 404);
		}
		$types = array('pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif');
		$ext   = strtolower(pathinfo($download_name, PATHINFO_EXTENSION));
		$name  = str_replace(array('"', '\\', "\r", "\n"), '', basename($download_name));
		while(ob_get_level() > 0){
			ob_end_clean();
		}
		header('Content-Type: ' . (isset($types[$ext]) ? $types[$ext] : 'application/octet-stream'));
		header('Content-Disposition: ' . (isset($types[$ext]) ? 'inline' : 'attachment') . '; filename="' . $name . '"');
		header('Content-Length: ' . filesize($path));
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: private, no-store');
		readfile($path);
		exit;
	}

	/**
	 * An expense's receipt, for whoever can see that expense in the list:
	 * Super Admins and admins see every expense, coordinators their own partner's.
	 */
	public function expenseFile($expense_id){
		$expense = $this->fmsm_enhanced->get_expense_by_id((int)$expense_id);
		if(!$expense){
			show_error('Expense not found.', 404);
		}
		$allowed = $this->auth_manager->is_admin()
			|| ($this->auth_manager->can_upload_expenses()
				&& (int)$expense['partner_id'] === (int)$this->session->userdata('fms_partner_id'));
		if(!$allowed){
			show_error('Access Denied: You do not have access to this receipt.', 403);
		}
		if(empty($expense['FileName'])){
			show_error('This expense has no file.', 404);
		}
		$this->send_private_file(FCPATH . 'assets/uploads/' . basename($expense['FileName']), $expense['FileName']);
	}

	/**
	 * Keep a generated report where only the person who generated it can open it:
	 * under a random name in assets/reports, remembered in their login session.
	 * Returns the address the page opens it from.
	 */
	private function keep_report($pdf, $filename){
		$dir = FCPATH . 'assets/reports/';
		if(!is_dir($dir)){
			mkdir($dir, 0755, TRUE);
		}
		// Clear reports older than a day, including the date-named copies saved by earlier versions
		foreach(glob($dir . '*.pdf') ?: array() as $old){
			if(preg_match('/^([a-f0-9]{32}|(Expense|Timesheet)_Report_.+)\.pdf$/', basename($old)) && filemtime($old) < time() - 86400){
				@unlink($old);
			}
		}
		$token = bin2hex(random_bytes(16));
		file_put_contents($dir . $token . '.pdf', $pdf);
		$reports = (array)$this->session->userdata('fms_reports');
		$reports[$token] = $filename;
		$this->session->set_userdata('fms_reports', array_slice($reports, -10, 10, TRUE));
		return base_url('reportFile/' . $token);
	}

	/** A report generated earlier in this login session */
	public function reportFile($token){
		$reports = (array)$this->session->userdata('fms_reports');
		if(!preg_match('/^[a-f0-9]{32}$/', (string)$token) || !isset($reports[$token])){
			show_error('This report is not available any more. Please generate it again.', 404);
		}
		$this->send_private_file(FCPATH . 'assets/reports/' . $token . '.pdf', $reports[$token]);
	}

	/** The signed-in user's own signature image (Settings page) */
	public function mySignature(){
		$signature = $this->fmsm_enhanced->get_signature_by_user_id($this->session->userdata('fms_user_id'));
		if(empty($signature['signature_file'])){
			show_error('No signature uploaded.', 404);
		}
		$this->send_private_file(FCPATH . 'assets/signatures/' . basename($signature['signature_file']), $signature['signature_file']);
	}

	/**
	 * Whether the signed-in user signs approvals and reports: coordinators,
	 * admins and Super Admins. Their name, position and organization are
	 * printed under their signature there.
	 */
	private function signs_approvals(){
		return $this->auth_manager->is_admin() || $this->auth_manager->is_coordinator();
	}

	/**
	 * Name, position and organization printed under a user's signature: the
	 * saved ones, else what the staff record gives (name, position or role
	 * label, partner).
	 */
	private function signature_details($user_id, $saved){
		$saved = is_array($saved) ? $saved : array();
		if(!empty($saved['signature_name'])){
			return array(
				'signature_name' => (string)$saved['signature_name'],
				'position'       => isset($saved['position']) ? (string)$saved['position'] : '',
				'organization'   => isset($saved['organization']) ? (string)$saved['organization'] : ''
			);
		}
		$user = $this->fmsm_enhanced->get_user_by_id($user_id);
		if(!$user){
			return array('signature_name' => '', 'position' => '', 'organization' => '');
		}
		return array(
			'signature_name' => $this->person_name($user),
			'position'       => !empty($user['position']) ? (string)$user['position'] : ucwords(str_replace('_', ' ', (string)$user['role_name'])),
			'organization'   => isset($user['partner_name']) ? (string)$user['partner_name'] : ''
		);
	}

	/**
	 * Save or remove the signed-in user's signature (Settings page, the only
	 * place signatures are managed). It goes on the timesheets they submit.
	 * Coordinators and admins also sign approvals and reports with it, and set
	 * the name, position and organization printed under it. A new image is
	 * optional when only those details change. Earlier images are kept for
	 * what was already signed.
	 */
	public function updateMySignature(){
		header('Content-Type: application/json');

		// AJAX POST only, so a cross-site form cannot replace someone's signature
		if($this->input->method() !== 'post' || !$this->input->is_ajax_request()){
			set_status_header(405);
			echo json_encode(['success' => false, 'message' => 'Invalid request.']); return;
		}

		$user_id  = (int)$this->session->userdata('fms_user_id');
		$key      = 'report_signature_' . $user_id;
		$existing = $this->fmsm_enhanced->get_signature_by_user_id($user_id);
		$existing = is_array($existing) ? $existing : array();

		if($this->input->post('remove') === '1'){
			if(!empty($existing['signature_file'])){
				$existing['signature_file'] = '';
				$this->fmsm_enhanced->save_setting($key, json_encode($existing), 'json', 'Signature for user ' . $user_id);
			}
			echo json_encode(['success' => true, 'removed' => true, 'message' => 'Signature removed. New timesheets will not be signed.']); return;
		}

		// Details printed under the signature: only for those who sign approvals and reports
		$details = NULL;
		if($this->signs_approvals() && $this->input->post('signature_name') !== NULL){
			$details = array(
				'signature_name' => trim((string)$this->input->post('signature_name')),
				'position'       => trim((string)$this->input->post('position')),
				'organization'   => trim((string)$this->input->post('organization'))
			);
			if($details['signature_name'] === '' || $details['position'] === ''){
				echo json_encode(['success' => false, 'message' => 'Full name and position are required.']); return;
			}
			if(mb_strlen($details['signature_name']) > 100 || mb_strlen($details['position']) > 100 || mb_strlen($details['organization']) > 150){
				echo json_encode(['success' => false, 'message' => 'Name and position can be up to 100 characters, organization up to 150.']); return;
			}
		}

		$upload = isset($_FILES['signature']) ? $_FILES['signature'] : NULL;
		$has_upload = $upload && $upload['error'] !== UPLOAD_ERR_NO_FILE;
		if(!$has_upload && ($details === NULL || empty($existing['signature_file']))){
			echo json_encode(['success' => false, 'message' => 'Please choose an image of your signature.']); return;
		}

		$file = isset($existing['signature_file']) ? (string)$existing['signature_file'] : '';
		if($has_upload){
			if($upload['error'] !== UPLOAD_ERR_OK){
				echo json_encode(['success' => false, 'message' => 'The image could not be uploaded. Please try again.']); return;
			}
			if($upload['size'] > 2 * 1024 * 1024){
				echo json_encode(['success' => false, 'message' => 'The image is too large (max 2 MB).']); return;
			}
			// Judge the file by its content, not its name or the browser's label
			$info  = @getimagesize($upload['tmp_name']);
			$types = array(IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg');
			if(!$info || !isset($types[$info[2]]) || $info[0] < 1 || $info[1] < 1 || $info[0] > 6000 || $info[1] > 6000){
				echo json_encode(['success' => false, 'message' => 'Only PNG or JPG images can be used as a signature.']); return;
			}

			$dir = FCPATH . 'assets/signatures/';
			if(!is_dir($dir)){
				mkdir($dir, 0755, TRUE);
			}
			$file = 'signature_' . $user_id . '_' . time() . '.' . $types[$info[2]];
			if(!move_uploaded_file($upload['tmp_name'], $dir . $file)){
				echo json_encode(['success' => false, 'message' => 'Could not save the image. Please try again.']); return;
			}
		}

		// The details sent, else the saved ones, else the staff record's
		$existing = array_merge($existing, $details !== NULL ? $details : $this->signature_details($user_id, $existing));
		$existing['user_id']        = $user_id;
		$existing['signature_file'] = $file;

		if(!$this->fmsm_enhanced->save_setting($key, json_encode($existing), 'json', 'Signature for user ' . $user_id)){
			echo json_encode(['success' => false, 'message' => 'Could not save your signature. Please try again.']); return;
		}
		$this->fmsm_enhanced->log_activity($user_id, 'update_signature', 'user', $user_id, $has_upload ? 'Signature updated' : 'Signature details updated');

		echo json_encode([
			'success'     => true,
			'message'     => $has_upload
				? ($this->signs_approvals() ? 'Signature saved. It will be added to what you submit, approve and generate from now on.' : 'Signature saved. It will be added to the timesheets you submit.')
				: 'Signature details saved. They will be printed under your signature from now on.',
			'preview_url' => base_url('mySignature') . '?v=' . substr(md5($file), 0, 8),
			'details'     => $this->signs_approvals() ? $this->signature_details($user_id, $existing) : NULL
		]);
	}

	/** The staff signature on a timesheet, for whoever can view that timesheet */
	public function timesheetSignature($timesheet_id){
		$timesheet = $this->fmsm_enhanced->get_timesheet_by_id((int)$timesheet_id);
		if(!$timesheet){
			show_error('Timesheet not found.', 404);
		}
		if(!$this->can_view_timesheet($timesheet)){
			show_error('Access Denied.', 403);
		}
		$path = $this->timesheet_signature_file($timesheet);
		if(!$path){
			show_error('This timesheet is not signed.', 404);
		}
		$this->send_private_file($path, basename($path));
	}

	/** Who may view a timesheet: its owner, Super Admins and admins, and coordinators of its partner */
	private function can_view_timesheet($timesheet){
		if((int)$timesheet['user_id'] === (int)$this->session->userdata('fms_user_id') || $this->auth_manager->is_admin()){
			return TRUE;
		}
		return $this->auth_manager->is_coordinator()
			&& (int)$timesheet['partner_id'] === (int)$this->session->userdata('fms_partner_id');
	}

	/**
	 * Who may change or delete a timesheet: whoever may view it (its owner,
	 * admins, and coordinators of its partner), as long as it is not approved.
	 */
	private function can_change_timesheet($timesheet){
		return $timesheet['status'] !== 'approved' && $this->can_view_timesheet($timesheet);
	}

	/**
	 * Give an existing (not approved) timesheet new daily entries for one month
	 * and resubmit it, signed with the owner's current signature (an earlier
	 * one is kept if they have none now). $m is one month from
	 * timesheet_entries_by_month(). Call inside a transaction.
	 */
	private function rewrite_timesheet($timesheet, $m, $staff_category, $now){
		$timesheet_data = array(
			'year'           => $m['year'],
			'month'          => $m['month'],
			'staff_category' => $staff_category,
			'total_hours'    => $m['hours'],
			'status'         => 'submitted',
			'submitted_at'   => $now
		);
		$signature = $this->user_signature_path($timesheet['user_id']);
		if($signature){
			$timesheet_data['signature_image'] = $signature;
			$timesheet_data['signature_date']  = $now;
		}
		$id = (int)$timesheet['timesheet_id'];
		$this->fmsm_enhanced->update_timesheet($id, $timesheet_data);
		$this->fmsm_enhanced->delete_timesheet_details($id);
		foreach($m['entries'] as $entry){
			$entry['timesheet_id'] = $id;
			$this->fmsm_enhanced->save_timesheet_detail($entry);
		}
	}

	/**
	 * Add new daily entries to an existing (not approved) timesheet and resubmit
	 * it, keeping its entries. $details are its current entries. Call inside a
	 * transaction.
	 */
	private function add_timesheet_entries($timesheet, $details, $entries, $now){
		$id    = (int)$timesheet['timesheet_id'];
		$total = 0;
		foreach($details as $d){
			$total += (float)$d['hours'];
		}
		foreach($entries as $entry){
			$entry['timesheet_id'] = $id;
			$this->fmsm_enhanced->save_timesheet_detail($entry);
			$total += (float)$entry['hours'];
		}
		$timesheet_data = array(
			'total_hours'  => round($total, 2),
			'status'       => 'submitted',
			'submitted_at' => $now
		);
		$signature = $this->user_signature_path($timesheet['user_id']);
		if($signature){
			$timesheet_data['signature_image'] = $signature;
			$timesheet_data['signature_date']  = $now;
		}
		$this->fmsm_enhanced->update_timesheet($id, $timesheet_data);
	}

	/**
	 * What makes two daily entries the same: date, work package and hours
	 * (the comment is not compared). The New Timesheet page builds the same key.
	 */
	private function timesheet_entry_key($date, $work_package, $hours){
		$wp = strtoupper(trim((string)$work_package));
		if(preg_match('/^WP\s*(\d+)/', $wp, $m)){
			$wp = 'WP' . (int)$m[1];
		}
		return substr(trim((string)$date), 0, 10) . '|' . $wp . '|' . number_format(round((float)$hours, 2), 2, '.', '');
	}

	/**
	 * Splits a month's entries into those its timesheet already has and the new
	 * ones. Each recorded entry matches one entry here, so a day entered twice
	 * in the file but recorded once counts once as recorded.
	 */
	private function split_recorded_entries($entries, $details){
		$have = array();
		foreach($details as $d){
			$k = $this->timesheet_entry_key($d['date'], $d['work_package'], $d['hours']);
			$have[$k] = ($have[$k] ?? 0) + 1;
		}
		$new = $recorded = array();
		foreach($entries as $e){
			$k = $this->timesheet_entry_key($e['date'], $e['work_package'], $e['hours']);
			if(!empty($have[$k])){
				$have[$k]--;
				$recorded[] = $e;
			} else {
				$new[] = $e;
			}
		}
		return array('new' => $new, 'recorded' => $recorded);
	}

	/** A user's current signature as a path under assets/, or NULL if they have none */
	private function user_signature_path($user_id){
		$signature = $this->fmsm_enhanced->get_signature_by_user_id($user_id);
		if(empty($signature['signature_file'])){
			return NULL;
		}
		$path = 'assets/signatures/' . basename($signature['signature_file']);
		return is_file(FCPATH . $path) ? $path : NULL;
	}

	/**
	 * The staff signature file for a timesheet: the one it was signed with when
	 * submitted, else the owner's current signature. NULL if there is none.
	 */
	private function timesheet_signature_file($timesheet){
		$saved = isset($timesheet['signature_image']) ? (string)$timesheet['signature_image'] : '';
		if(preg_match('#^assets/(uploads/)?signatures/[^/]+$#', $saved) && is_file(FCPATH . $saved)){
			return FCPATH . $saved;
		}
		$current = $this->user_signature_path($timesheet['user_id']);
		return $current ? FCPATH . $current : NULL;
	}

	/** An image as a data: URI for PDFs, with its type read from the file itself */
	private function image_data_uri($path){
		$info = @getimagesize($path);
		$mime = ($info && in_array($info['mime'], array('image/png', 'image/jpeg', 'image/gif'), TRUE)) ? $info['mime'] : 'image/png';
		return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
	}

	// ==================== END PROTECTED FILES ====================

	// ============================================================
	// OTHER FILES – WORK PACKAGES, FILES & VERSIONS
	// ============================================================

	/**
	 * Folder view – 7 Work Package cards.
	 * Accessible by Super Admin and Local Coordinators only.
	 */
	public function otherFiles(){
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: You do not have permission to view Other Files.', 403);
		}

		$this->data['title'] = 'FMS - Other Files';

		$user_id    = $this->session->userdata('fms_user_id');
		$partner_id = $this->session->userdata('fms_partner_id');

		$this->data['partner_filter']  = NULL;
		$this->data['filter_partners'] = array();
		if($this->auth_manager->is_super_admin()){
			$this->data['partner_filter']  = $this->other_files_partner_filter();
			$this->data['work_packages']   = $this->fmsm_enhanced->get_work_packages($this->data['partner_filter']);
			$this->data['filter_partners'] = $this->fmsm_enhanced->get_partners_with_file_counts();
		} else {
			// Coordinator sees counts for their own partner only
			$this->data['work_packages'] = $this->fmsm_enhanced->get_work_packages($partner_id);
		}

		$this->load->view('pages/otherfiles', $this->data);
	}

	/**
	 * Super Admin's partner filter on the Other Files pages:
	 * a valid partner ID from ?partner=, or NULL for all partners.
	 */
	private function other_files_partner_filter(){
		$partner = $this->input->get('partner', TRUE);
		if(!ctype_digit((string)$partner) || !$this->fmsm_enhanced->get_partner_by_id($partner)){
			return NULL;
		}
		return (int)$partner;
	}

	/**
	 * Whether the signed-in user may open this Other Files record. Super Admins see
	 * every file; a coordinator sees only the files they uploaded for their own
	 * partner, the same files their list shows them.
	 */
	private function can_access_other_file($file){
		if(empty($file)){
			return FALSE;
		}
		if($this->auth_manager->is_super_admin()){
			return TRUE;
		}
		return $this->auth_manager->is_coordinator()
			&& (int)$file['partner_id'] === (int)$this->session->userdata('fms_partner_id')
			&& (int)$file['uploaded_by'] === (int)$this->session->userdata('fms_user_id');
	}

	/**
	 * File list view for a specific Work Package.
	 */
	public function otherFilesWP($wp_id){
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied: You do not have permission to view Other Files.', 403);
		}

		$wp = $this->fmsm_enhanced->get_work_package_by_id($wp_id);
		if(!$wp){
			show_error('Work Package not found.', 404);
		}

		$partner_id = $this->session->userdata('fms_partner_id');
		$user_id    = $this->session->userdata('fms_user_id');

		$this->data['partner_filter']  = NULL;
		$this->data['filter_partners'] = array();
		if($this->auth_manager->is_super_admin()){
			$this->data['partner_filter']  = $this->other_files_partner_filter();
			$this->data['filter_partners'] = $this->fmsm_enhanced->get_partners_with_file_counts($wp_id);
			$files = $this->fmsm_enhanced->get_files_by_wp($wp_id, $this->data['partner_filter']);
		} else {
			// Coordinators see only files they uploaded
			$files = $this->fmsm_enhanced->get_files_by_wp($wp_id, $partner_id, $user_id);
		}

		$this->data['title']        = 'FMS - Other Files / ' . $wp['code'];
		$this->data['wp']           = $wp;
		$this->data['files']        = $files;
		$this->data['partner_id']   = $partner_id;

		$this->load->view('pages/otherfilesWP', $this->data);
	}

	/**
	 * Handle file upload (AJAX POST → JSON).
	 * - If file_id is provided, creates a new version of an existing file.
	 * - Otherwise creates a new file record + v1.
	 */
	public function uploadOtherFile(){
		ob_start();   // Trap any PHP warnings/notices so they don't corrupt the JSON response
		header('Content-Type: application/json');

		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_coordinator()){
			ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Access denied.']); return;
		}

		$wp_id        = (int)$this->input->post('wp_id');
		$file_id      = (int)$this->input->post('file_id');   // 0 → new file
		$description  = $this->input->post('description');
		$display_name = trim($this->input->post('display_name'));
		$user_id      = $this->session->userdata('fms_user_id');
		$partner_id   = $this->session->userdata('fms_partner_id');

		if(!$this->fmsm_enhanced->get_work_package_by_id($wp_id)){
			ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Invalid work package.']); return;
		}

		if($file_id > 0 && !$this->can_access_other_file($this->fmsm_enhanced->get_other_file_by_id($file_id))){
			ob_end_clean(); echo json_encode(['success' => false, 'message' => 'You cannot add a version to this file.']); return;
		}

		if(empty($_FILES['upload_file']['name'])){
			ob_end_clean(); echo json_encode(['success' => false, 'message' => 'No file selected.']); return;
		}

		$allowed_ext = ['pdf','doc','docx','xls','xlsx','ppt','pptx','txt','zip','rar','png','jpg','jpeg'];
		$file_tmp    = $_FILES['upload_file']['tmp_name'];
		$file_orig   = $_FILES['upload_file']['name'];
		$file_size   = $_FILES['upload_file']['size'];
		$file_mime   = $_FILES['upload_file']['type'];
		$ext         = strtolower(pathinfo($file_orig, PATHINFO_EXTENSION));

		if(!in_array($ext, $allowed_ext)){
			ob_end_clean(); echo json_encode(['success' => false, 'message' => 'File type not allowed. Allowed: ' . implode(', ', $allowed_ext)]); return;
		}
		if($file_size > 20 * 1024 * 1024){
			ob_end_clean(); echo json_encode(['success' => false, 'message' => 'File too large (max 20 MB).']); return;
		}

		// Get partner short name for filename
		$partner_info  = $this->fmsm_enhanced->get_all_partners();
		$partner_short = 'UNK';
		foreach($partner_info as $p){
			if($p['partner_id'] == $partner_id){
				$partner_short = strtoupper($p['short_name'] ?? 'UNK');
				break;
			}
		}
		if($this->auth_manager->is_super_admin() && $file_id > 0){
			$existing      = $this->fmsm_enhanced->get_other_file_by_id($file_id);
			$partner_short = $existing ? strtoupper($existing['partner_short_name'] ?? 'SADMIN') : 'SADMIN';
			$partner_id    = $existing ? $existing['partner_id'] : $partner_id;
		} elseif($this->auth_manager->is_super_admin() && $file_id == 0){
			$partner_short = 'SADMIN';
		}

		$version_num = ($file_id > 0) ? $this->fmsm_enhanced->get_next_version_number($file_id) : 1;
		$datetime    = date('Ymd_His');
		$stored_name = $partner_short . '_' . $datetime . '_v' . $version_num . '.' . $ext;
		$dest_path   = FCPATH . 'assets/otherfiles/' . $stored_name;

		if(!move_uploaded_file($file_tmp, $dest_path)){
			ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Failed to save file. Check server permissions.']); return;
		}

		if($file_id == 0){
			if(empty($display_name)) $display_name = pathinfo($file_orig, PATHINFO_FILENAME);
			$file_id = $this->fmsm_enhanced->create_other_file([
				'wp_id'        => $wp_id,
				'partner_id'   => $partner_id,
				'display_name' => $display_name,
				'description'  => $description,
				'uploaded_by'  => $user_id,
			]);
			if(!$file_id){
				ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Failed to create file record in database.']); return;
			}
		}

		$version_id = $this->fmsm_enhanced->create_file_version([
			'file_id'        => $file_id,
			'version_number' => $version_num,
			'stored_name'    => $stored_name,
			'original_ext'   => $ext,
			'file_size'      => $file_size,
			'mime_type'      => $file_mime,
			'description'    => $description,
			'uploaded_by'    => $user_id,
		]);
		if(!$version_id){
			ob_end_clean(); echo json_encode(['success' => false, 'message' => 'Failed to save file version in database.']); return;
		}

		// ── Both DB writes confirmed — send notifications, then return success ──
		$uploader      = $this->fmsm_enhanced->get_user_by_id($user_id);
		$uploader_name  = $uploader ? trim(($uploader['first_name'] ?? '') . ' ' . ($uploader['last_name'] ?? '')) : 'User';
		$uploader_email = $uploader['email'] ?? '';
		$wp_info        = $this->fmsm_enhanced->get_work_package_by_id($wp_id);
		$partner_name   = $uploader['partner_name'] ?? '';
		if($this->auth_manager->is_super_admin()) $partner_name = 'GREATER (Super Admin)';

		if($uploader_email){
			$sa_emails = $this->auth_manager->is_super_admin()
				? []
				: $this->fmsm_enhanced->get_super_admin_emails();

			$this->fms_mailer->file_uploaded($uploader_email, $uploader_name, [
				'display_name'      => $display_name ?: pathinfo($file_orig, PATHINFO_FILENAME),
				'original_filename' => $file_orig,
				'wp_code'           => $wp_info['code'] ?? ('WP' . $wp_id),
				'wp_name'           => $wp_info['name'] ?? '',
				'partner_name'      => $partner_name,
				'version_number'    => $version_num,
			], $sa_emails);
		}

		// Discard any buffered noise and return clean JSON
		ob_end_clean();
		echo json_encode([
			'success'     => true,
			'message'     => 'File uploaded successfully as version v' . $version_num . '.',
			'stored_name' => $stored_name,
			'version'     => $version_num,
			'file_id'     => $file_id,
		]);
	}

	/**
	 * Return JSON list of all versions for a file (AJAX).
	 */
	public function getFileVersions($file_id){
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_coordinator()){
			echo json_encode(['success' => false, 'message' => 'Access denied.']);
			return;
		}

		$file = $this->fmsm_enhanced->get_other_file_by_id($file_id);
		if(!$this->can_access_other_file($file)){
			echo json_encode(['success' => false, 'message' => $file ? 'Access denied.' : 'File not found.']);
			return;
		}
		$versions = $this->fmsm_enhanced->get_file_versions($file_id);

		echo json_encode([
			'success'  => true,
			'file'     => $file,
			'versions' => $versions,
		]);
	}

	/**
	 * Serve a file for download.
	 */
	public function downloadOtherFileVersion($version_id){
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_coordinator()){
			show_error('Access Denied.', 403);
		}

		$version = $this->fmsm_enhanced->get_version_by_id($version_id);
		if(!$version){
			show_error('Version not found.', 404);
		}
		if(!$this->can_access_other_file($this->fmsm_enhanced->get_other_file_by_id($version['file_id']))){
			show_error('Access Denied: You do not have access to this file.', 403);
		}

		$file_path = FCPATH . 'assets/otherfiles/' . basename($version['stored_name']);
		if(!file_exists($file_path)){
			show_error('File not found on server.', 404);
		}

		$this->load->helper('download');
		force_download($file_path, NULL);
	}

	/**
	 * Delete a file group and all its versions (Super Admin only).
	 */
	public function deleteOtherFile($file_id){
		if(!$this->auth_manager->is_super_admin()){
			show_error('Access Denied: Only Super Admins can delete files.', 403);
		}

		// Delete physical files from disk
		$versions = $this->fmsm_enhanced->get_file_versions($file_id);
		foreach($versions as $v){
			$path = FCPATH . 'assets/otherfiles/' . $v['stored_name'];
			if(file_exists($path)){
				unlink($path);
			}
		}

		if($this->fmsm_enhanced->delete_other_file($file_id)){
			$this->session->set_flashdata('success', 'File and all its versions deleted successfully.');
		} else {
			$this->session->set_flashdata('error', 'Failed to delete file.');
		}

		// Return to referrer or generic WP list
		$ref = $this->input->server('HTTP_REFERER');
		redirect($ref ? $ref : 'otherFiles');
	}

	// ==================== END OTHER FILES ====================

	// ============================================================
	// OTHER FILE COMMENTS
	// ============================================================

	/** Return JSON comments for a file */
	public function getFileComments($file_id){
		if(!$this->auth_manager->is_super_admin() && !$this->auth_manager->is_coordinator()){
			echo json_encode(['success' => false, 'message' => 'Access denied.']); return;
		}
		if(!$this->can_access_other_file($this->fmsm_enhanced->get_other_file_by_id($file_id))){
			echo json_encode(['success' => false, 'message' => 'Access denied.']); return;
		}
		$comments = $this->fmsm_enhanced->get_comments_by_file($file_id);
		echo json_encode(['success' => true, 'comments' => $comments]);
	}

	/** Add a comment (Super Admin only) */
	public function addFileComment(){
		if(!$this->auth_manager->is_super_admin()){
			echo json_encode(['success' => false, 'message' => 'Only Super Admins can add comments.']); return;
		}
		$file_id = (int)$this->input->post('file_id');
		$comment = trim($this->input->post('comment'));
		if(!$file_id || empty($comment)){
			echo json_encode(['success' => false, 'message' => 'Comment cannot be empty.']); return;
		}
		$id = $this->fmsm_enhanced->add_file_comment([
			'file_id'  => $file_id,
			'user_id'  => $this->session->userdata('fms_user_id'),
			'comment'  => $comment,
		]);
		if($id){
			$comments = $this->fmsm_enhanced->get_comments_by_file($file_id);
			echo json_encode(['success' => true, 'message' => 'Comment added.', 'comments' => $comments]);
		} else {
			echo json_encode(['success' => false, 'message' => 'Failed to save comment.']);
		}
	}

	/** Delete a comment (Super Admin only) */
	public function deleteFileComment($comment_id){
		if(!$this->auth_manager->is_super_admin()){
			echo json_encode(['success' => false, 'message' => 'Access denied.']); return;
		}
		$ok = $this->fmsm_enhanced->delete_file_comment($comment_id);
		echo json_encode(['success' => $ok]);
	}

	// ==================== END COMMENTS ====================

	// ============================================================
	// PROFILE
	// ============================================================

	public function profile(){
		$this->data['title'] = 'FMS - My Profile';

		$user_id  = $this->session->userdata('fms_user_id');
		$staff_id = $this->session->userdata('fms_staff_id');

		$this->data['profile_user']  = $this->fmsm_enhanced->get_user_by_id($user_id);
		$this->data['profile_staff'] = $this->fmsm_enhanced->get_staff_by_id($staff_id);

		$this->load->view('pages/profile', $this->data);
	}

	/** Update personal info (name, phone, position) */
	public function updateProfile(){
		$user_id  = $this->session->userdata('fms_user_id');
		$staff_id = $this->session->userdata('fms_staff_id');

		$first_name = trim($this->input->post('first_name'));
		$last_name  = trim($this->input->post('last_name'));
		$phone      = trim($this->input->post('phone'));
		$department = trim($this->input->post('department'));

		if(empty($first_name) || empty($last_name)){
			$this->session->set_flashdata('profile_error', 'First name and last name are required.');
			redirect('profile');
		}

		$this->db->where('staff_id', $staff_id)->update('staff', [
			'first_name' => $first_name,
			'last_name'  => $last_name,
			'phone'      => $phone,
			'department' => $department,
		]);

		// Refresh session name fields
		$this->session->set_userdata([
			'fms_fname' => $first_name,
			'fms_lname' => $last_name,
			'fms_name'  => $first_name . ' ' . $last_name,
		]);

		$this->session->set_flashdata('profile_success', 'Profile updated successfully.');
		redirect('profile');
	}

	/** Change password */
	public function updatePassword(){
		$user_id      = $this->session->userdata('fms_user_id');
		$current_pass = $this->input->post('current_password');
		$new_pass     = $this->input->post('new_password');
		$confirm_pass = $this->input->post('confirm_password');

		if($this->fmsm_enhanced->is_password_locked($user_id)){
			$this->session->set_flashdata('password_error', 'This is a shared account: its password is managed by the GREATER project and cannot be changed here.');
			redirect('profile#change-password');
		}

		if(empty($current_pass) || empty($new_pass) || empty($confirm_pass)){
			$this->session->set_flashdata('password_error', 'All password fields are required.');
			redirect('profile#change-password');
		}

		if($new_pass !== $confirm_pass){
			$this->session->set_flashdata('password_error', 'New password and confirmation do not match.');
			redirect('profile#change-password');
		}

		if(strlen($new_pass) < 6){
			$this->session->set_flashdata('password_error', 'New password must be at least 6 characters.');
			redirect('profile#change-password');
		}

		// Verify current password
		$row = $this->db->where('user_id', $user_id)
		               ->where('password', sha1($current_pass))
		               ->get('users')->row_array();

		if(!$row){
			$this->session->set_flashdata('password_error', 'Current password is incorrect.');
			redirect('profile#change-password');
		}

		$this->db->where('user_id', $user_id)->update('users', ['password' => sha1($new_pass), 'force_password_change' => 0]);
		$this->session->unset_userdata('fms_force_change');

		// Notify user by email
		$user = $this->fmsm_enhanced->get_user_by_id($user_id);
		if($user && !empty($user['email'])){
			$name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
			$this->fms_mailer->password_changed($user['email'], $name);
		}

		$this->session->set_flashdata('password_success', 'Password changed successfully.');
		redirect('profile#change-password');
	}

	// ==================== END PROFILE ====================

	// ============================================
	// FOREX EXCHANGE
	// ============================================

	public function forexExchange(){
		if(!$this->auth_manager->can_access_forex()){
			show_error('Access Denied', 403);
		}
		$supported  = $this->fmsm_enhanced->forex_partner_rates_supported();
		$partner_id = $supported ? $this->forex_scope($this->input->get('scope', TRUE), TRUE) : NULL;
		$partner    = $partner_id ? $this->fmsm_enhanced->get_partner_by_id($partner_id) : NULL;

		$this->data['title']  = 'FMS - Forex Exchange';
		$this->data['rates']  = $this->fmsm_enhanced->get_all_forex_rates($partner_id);
		$this->data['stats']  = $this->fmsm_enhanced->get_forex_stats($partner_id);
		$this->data['forex_supported']   = $supported;
		$this->data['forex_scope_value'] = $partner_id ?: 'default';
		$this->data['forex_scope_name']  = $partner ? $partner['name'] : 'Shared default rates';
		$this->data['can_edit_rates']    = $supported && $this->auth_manager->can_edit_forex_rates($partner_id);
		$this->data['forex_partners']    = $this->auth_manager->get_accessible_partners();
		$this->load->view('pages/forexexchange', $this->data);
	}

	/**
	 * Whose rates a request is about: a partner ID, or NULL for the shared default rates.
	 * A Super Admin can choose any of them. A coordinator always gets their own partner,
	 * except when viewing the shared default rates, which they cannot change.
	 */
	private function forex_scope($requested, $viewing = FALSE){
		if($this->auth_manager->is_super_admin()){
			if(!ctype_digit((string)$requested)){
				return NULL;
			}
			if(!$this->fmsm_enhanced->get_partner_by_id($requested)){
				show_error('Partner not found', 404);
			}
			return (int)$requested;
		}
		if($viewing && $requested === 'default'){
			return NULL;
		}
		return (int)$this->session->userdata('fms_partner_id') ?: NULL;
	}

	private function forex_page_url($partner_id){
		return $this->auth_manager->is_super_admin() ? 'forexExchange?scope=' . ($partner_id ?: 'default') : 'forexExchange';
	}

	public function saveForexRate(){
		if(!$this->auth_manager->can_access_forex()){
			show_error('Access Denied', 403);
		}
		$partner_id = $this->forex_scope($this->input->post('scope', TRUE));
		if(!$this->auth_manager->can_edit_forex_rates($partner_id)){
			show_error('Access Denied', 403);
		}
		$back = $this->forex_page_url($partner_id);
		if(!$this->fmsm_enhanced->forex_partner_rates_supported()){
			$this->session->set_flashdata('error', 'Rates cannot be changed until the database update is applied.');
			redirect($back);
			return;
		}

		$date      = $this->input->post('rate_date', TRUE);
		$rate      = $this->input->post('rate', TRUE);
		$direction = $this->input->post('direction', TRUE) ?: 'eur_to_rwf';
		$user_id   = $this->session->userdata('fms_user_id');

		if(empty($date) || empty($rate)){
			$this->session->set_flashdata('error', 'Date and rate are required.');
			redirect($back);
			return;
		}
		if(!in_array($direction, ['eur_to_rwf', 'rwf_to_eur'], TRUE)){
			$this->session->set_flashdata('error', 'Invalid direction.');
			redirect($back);
			return;
		}
		if(!is_numeric($rate) || floatval($rate) <= 0){
			$this->session->set_flashdata('error', 'Rate must be a positive number.');
			redirect($back);
			return;
		}
		$date_obj = DateTime::createFromFormat('Y-m-d', $date);
		if(!$date_obj){
			$this->session->set_flashdata('error', 'Invalid date format.');
			redirect($back);
			return;
		}
		$rwf_per_eur = $this->forex_rate_to_rwf_per_eur($rate, $direction);
		if($rwf_per_eur === NULL){
			$this->session->set_flashdata('error', 'That rate does not fit the selected direction. Example: 1 EUR = 1,700 RWF, or 1 RWF = 0.000588 EUR.');
			redirect($back);
			return;
		}

		$this->fmsm_enhanced->save_forex_rate($date, $rwf_per_eur, $user_id, $partner_id);
		$this->session->set_flashdata('success', 'Rate for ' . date('d M Y', strtotime($date)) . ' saved: 1 EUR = ' . number_format($rwf_per_eur, 2) . ' RWF (1 RWF = ' . number_format(1 / $rwf_per_eur, 6) . ' EUR).');
		redirect($back);
	}

	/**
	 * Convert a rate entered in either direction to the stored form (1 EUR = X RWF).
	 * Returns NULL if it cannot be a EUR/RWF rate: 1 EUR is always worth more than
	 * 1 RWF, which also catches a rate entered under the wrong direction.
	 */
	private function forex_rate_to_rwf_per_eur($rate, $direction){
		if(!is_numeric($rate) || floatval($rate) <= 0){
			return NULL;
		}
		$rwf_per_eur = $direction === 'rwf_to_eur' ? 1 / floatval($rate) : floatval($rate);
		return ($rwf_per_eur >= 1 && $rwf_per_eur <= 999999.9999) ? round($rwf_per_eur, 4) : NULL;
	}

	public function uploadForexExcel(){
		if(!$this->auth_manager->can_access_forex()){
			echo json_encode(['success' => false, 'message' => 'Access denied.']); return;
		}
		if(!$this->input->is_ajax_request()){
			show_error('Invalid request', 403);
		}
		$partner_id = $this->forex_scope($this->input->post('scope', TRUE));
		if(!$this->auth_manager->can_edit_forex_rates($partner_id)){
			echo json_encode(['success' => false, 'message' => 'Access denied.']); return;
		}
		if(!$this->fmsm_enhanced->forex_partner_rates_supported()){
			echo json_encode(['success' => false, 'message' => 'Rates cannot be changed until the database update is applied.']); return;
		}
		if(empty($_FILES['forex_file']['name'])){
			echo json_encode(['success' => false, 'message' => 'No file uploaded.']); return;
		}
		if($_FILES['forex_file']['error'] !== UPLOAD_ERR_OK){
			echo json_encode(['success' => false, 'message' => 'Upload error.']); return;
		}
		$direction = $this->input->post('direction', TRUE) ?: 'eur_to_rwf';
		if(!in_array($direction, ['eur_to_rwf', 'rwf_to_eur'], TRUE)){
			echo json_encode(['success' => false, 'message' => 'Invalid direction.']); return;
		}

		require_once FCPATH . 'vendor/autoload.php';

		try {
			$spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['forex_file']['tmp_name']);
			$sheet       = $spreadsheet->getActiveSheet();
			$rows        = [];
			$invalid     = 0;

			foreach($sheet->getRowIterator(2) as $row){ // skip header row 1
				$cells = $row->getCellIterator();
				$cells->setIterateOnlyExistingCells(false);
				$cols = [];
				foreach($cells as $cell){ $cols[] = $cell->getValue(); }

				$raw_date = $cols[0] ?? '';
				$raw_rate = $cols[1] ?? '';

				if(empty($raw_date) && empty($raw_rate)) continue; // blank row

				// Parse date — could be Excel serial or string
				$date_str = '';
				if(is_numeric($raw_date) && $raw_date > 0){
					$dt = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($raw_date);
					$date_str = $dt->format('Y-m-d');
				} elseif(!empty($raw_date)){
					// Try common string formats
					$dt = date_create($raw_date);
					$date_str = $dt ? $dt->format('Y-m-d') : '';
				}

				$rwf_per_eur = $this->forex_rate_to_rwf_per_eur($raw_rate, $direction);
				if(empty($date_str) || $rwf_per_eur === NULL){
					$invalid++;
					continue;
				}

				$rows[] = ['date' => $date_str, 'rate' => $rwf_per_eur];
			}

			if(empty($rows)){
				echo json_encode(['success' => false, 'message' => 'No valid rows found in the file. Make sure column A = Date, column B = Rate, and the selected direction matches the rates in the file.']);
				return;
			}

			$user_id = $this->session->userdata('fms_user_id');
			$result  = $this->fmsm_enhanced->bulk_save_forex_rates($rows, $user_id, $partner_id);
			$invalid += count($result['errors']);

			$msg = $result['inserted'] . ' rate(s) added, ' . $result['updated'] . ' updated.';
			if($invalid > 0){
				$msg .= ' Skipped ' . $invalid . ' invalid row(s).';
			}
			echo json_encode(['success' => true, 'message' => $msg]);

		} catch(Exception $e){
			echo json_encode(['success' => false, 'message' => 'Could not read file: ' . $e->getMessage()]);
		}
	}

	public function deleteForexRate($id){
		if(!$this->auth_manager->can_access_forex()){
			show_error('Access Denied', 403);
		}
		// The partner on the rate itself decides, so a rate cannot be deleted by guessing its ID
		$rate       = $this->fmsm_enhanced->get_forex_rate_by_id($id);
		$partner_id = $rate['partner_id'] ?? NULL;
		if(!$rate || !$this->auth_manager->can_edit_forex_rates($partner_id)){
			show_error('Access Denied', 403);
		}
		if(!$this->fmsm_enhanced->forex_partner_rates_supported()){
			$this->session->set_flashdata('error', 'Rates cannot be changed until the database update is applied.');
			redirect($this->forex_page_url($partner_id));
			return;
		}
		$this->fmsm_enhanced->delete_forex_rate($id);
		$this->session->set_flashdata('success', 'Rate deleted.');
		redirect($this->forex_page_url($partner_id));
	}

	public function downloadForexTemplate(){
		if(!$this->auth_manager->can_access_forex()){
			show_error('Access Denied', 403);
		}
		require_once FCPATH . 'vendor/autoload.php';

		$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
		$sheet = $spreadsheet->getActiveSheet();
		$sheet->setTitle('Forex Rates');

		// Header row
		$rwf_to_eur = $this->input->get('direction', TRUE) === 'rwf_to_eur';

		$sheet->setCellValue('A1', 'Date (YYYY-MM-DD)');
		$sheet->setCellValue('B1', $rwf_to_eur ? 'Rate (1 RWF = X EUR)' : 'Rate (1 EUR = X RWF)');

		// Style header
		$headerStyle = [
			'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
			'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '696cff']],
		];
		$sheet->getStyle('A1:B1')->applyFromArray($headerStyle);
		$sheet->getColumnDimension('A')->setWidth(22);
		$sheet->getColumnDimension('B')->setWidth(24);

		// Sample rows
		$samples = [
			['2023-01-01', 1120.50],
			['2023-01-02', 1121.00],
			['2023-01-03', 1119.75],
		];
		$r = 2;
		foreach($samples as $s){
			$sheet->setCellValue('A'.$r, $s[0]);
			$sheet->setCellValue('B'.$r, $rwf_to_eur ? round(1 / $s[1], 6) : $s[1]);
			$r++;
		}

		// Freeze header
		$sheet->freezePane('A2');

		$writer   = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
		$filename = $rwf_to_eur ? 'forex_rates_rwf_to_eur_template.xlsx' : 'forex_rates_template.xlsx';

		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Cache-Control: max-age=0');
		$writer->save('php://output');
		exit;
	}

	public function getForexRate(){
		// Rate lookup for the expense form: same roles that can open that form
		if(!$this->auth_manager->can_upload_expenses()){
			echo json_encode(['success' => false, 'message' => 'Access denied.']); return;
		}
		$date = $this->input->get('date', TRUE);
		if(empty($date)){
			echo json_encode(['success' => false, 'message' => 'No date provided.']);
			return;
		}
		// A coordinator always gets their own partner's rate; an admin picks the partner on the form
		$partner_id = $this->auth_manager->is_coordinator()
			? $this->session->userdata('fms_partner_id')
			: (int)$this->input->get('partner_id', TRUE);
		$row = $this->fmsm_enhanced->find_forex_rate($date, $partner_id);

		if($row){
			echo json_encode(['success' => true, 'rate' => (float)$row['rwf_per_eur'], 'rate_date' => $row['rate_date'], 'source' => $row['source']]);
		} else {
			echo json_encode(['success' => false, 'message' => 'No exchange rate found for this date or earlier.']);
		}
	}

	// ==================== END FOREX ====================

	// ============================================
	// USER SETTINGS
	// ============================================

	public function settings(){
		$this->data['title'] = 'FMS - Settings';

		$user_id = $this->session->userdata('fms_user_id');
		$this->data['notifications_supported'] = $this->fmsm_enhanced->email_notifications_supported();
		$this->data['notifications_enabled']   = $this->fmsm_enhanced->get_email_notification_preference($user_id);

		$signature = $this->user_signature_path($user_id);
		$this->data['signature_url'] = $signature ? base_url('mySignature') . '?v=' . substr(md5($signature), 0, 8) : '';
		$this->data['signs_approvals'] = $this->signs_approvals();
		$this->data['signature_details'] = $this->signature_details($user_id, $this->fmsm_enhanced->get_signature_by_user_id($user_id));

		$this->load->view('pages/settings', $this->data);
	}

	public function updateNotificationPreference(){
		header('Content-Type: application/json');

		// AJAX POST only, so a link or a cross-site form cannot change the setting
		if($this->input->method() !== 'post' || !$this->input->is_ajax_request()){
			set_status_header(405);
			echo json_encode(['success' => false, 'message' => 'Invalid request.']); return;
		}

		$enabled = $this->input->post('enabled');
		if($enabled !== '0' && $enabled !== '1'){
			set_status_header(400);
			echo json_encode(['success' => false, 'message' => 'Invalid value.']); return;
		}

		if(!$this->fmsm_enhanced->email_notifications_supported()){
			set_status_header(503);
			echo json_encode(['success' => false, 'message' => 'This setting is not available yet. Please contact your administrator.']); return;
		}

		// Always the logged-in user: the target is never taken from the request
		$user_id = $this->session->userdata('fms_user_id');
		if(!$this->fmsm_enhanced->set_email_notification_preference($user_id, $enabled === '1')){
			set_status_header(500);
			echo json_encode(['success' => false, 'message' => 'Could not save your preference. Please try again.']); return;
		}

		$state = $enabled === '1' ? 'enabled' : 'disabled';
		$this->fmsm_enhanced->log_activity($user_id, 'update_email_notifications', 'user', $user_id, 'Email notifications ' . $state);

		echo json_encode(['success' => true, 'enabled' => $enabled === '1', 'message' => 'Email notifications ' . $state . '.']);
	}

	// ==================== END USER SETTINGS ====================

	// ============================================================
	// FORCED PASSWORD CHANGE (first login / after reset)
	// ============================================================

	public function changePassword(){
		$this->refuse_locked_password();
		$this->data['title'] = 'Set Your New Password – GREATER FMS';
		$this->load->view('pages/change_password_forced', $this->data);
	}

	public function processChangePassword(){
		$this->refuse_locked_password();
		$user_id      = $this->session->userdata('fms_user_id');
		$new_pass     = $this->input->post('new_password');
		$confirm_pass = $this->input->post('confirm_password');

		if(empty($new_pass) || empty($confirm_pass)){
			$this->session->set_flashdata('error', 'Both password fields are required.');
			redirect('changePassword');
			return;
		}
		if(strlen($new_pass) < 6){
			$this->session->set_flashdata('error', 'Password must be at least 6 characters.');
			redirect('changePassword');
			return;
		}
		if($new_pass !== $confirm_pass){
			$this->session->set_flashdata('error', 'Passwords do not match.');
			redirect('changePassword');
			return;
		}

		$this->db->where('user_id', $user_id)->update('users', [
			'password'              => sha1($new_pass),
			'force_password_change' => 0,
		]);
		$this->session->unset_userdata('fms_force_change');

		// Notify by email
		$user = $this->fmsm_enhanced->get_user_by_id($user_id);
		if($user && !empty($user['email'])){
			$name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
			$this->fms_mailer->password_changed($user['email'], $name);
		}

		$this->session->set_flashdata('success', 'Password set successfully. Welcome to GREATER FMS!');
		redirect('/');
	}

	/** A shared account (the reviewer account): its password is set by a Super Admin only */
	private function refuse_locked_password(){
		$user_id = (int)$this->session->userdata('fms_user_id');
		if(!$user_id || !$this->fmsm_enhanced->is_password_locked($user_id)){
			return;
		}
		// Never leave a shared account stuck on the forced password change
		$this->db->where('user_id', $user_id)->update('users', array('force_password_change' => 0));
		$this->session->unset_userdata('fms_force_change');
		$this->session->set_flashdata('error', 'This is a shared account: its password is managed by the GREATER project and cannot be changed here.');
		redirect($this->auth_manager->is_deliverable_viewer() ? 'deliverables' : '/');
	}

	// ============================================================
	// EMAIL NOTIFICATION TESTER  (Super Admin only)
	// ============================================================

	public function emailTester(){
		if(!$this->auth_manager->is_super_admin()){
			show_error('Access Denied', 403);
		}
		$this->data['title']       = 'FMS – Email Notification Tester';
		$this->data['all_partners'] = $this->fmsm_enhanced->get_all_partners();
		$this->load->view('pages/email_tester', $this->data);
	}

	public function sendTestEmail(){
		// Buffer everything so no stray output can break the JSON response
		ob_start();
		header('Content-Type: application/json');
		if(!$this->auth_manager->is_super_admin()){
			ob_end_clean();
			echo json_encode(['success'=>false,'message'=>'Access denied.']); return;
		}

		$to    = trim($this->input->post('email'));
		$type  = $this->input->post('type');

		if(!filter_var($to, FILTER_VALIDATE_EMAIL)){
			echo json_encode(['success'=>false,'message'=>'Invalid email address.']); return;
		}

		$this->fms_mailer->ignore_preferences = true;

		// Mock data for each email type
		$mock_ts = [
			'timesheet_id'=>1,'month'=>5,'year'=>2026,
			'total_hours'=>160,'staff_category'=>'Academic Staff',
			'status'=>'submitted','submitted_at'=>date('Y-m-d H:i:s'),
		];
		$mock_expense = [
			'expense_id'=>1,'FileName'=>'Q1_2026_Invoice.pdf',
			'Amount'=>1250.00,'Currency'=>'EUR','Category'=>'Travel',
			'WorkPackage'=>'WP3','Date'=>date('Y-m-d'),
		];
		$mock_report = [
			'report_id'=>1,'month'=>5,'year'=>2026,
			'partner_name'=>'HBRS University','status'=>'submitted',
		];

		$ok = false;
		switch($type){
			case 'account_created':
				$ok = $this->fms_mailer->account_created($to, 'John Doe', 'Temp@1234', 'Member'); break;
			case 'deliverable_shared':
				$ok = $this->fms_mailer->deliverable_shared($to, 'John Doe', ['code' => 'D5.1', 'title' => 'Training Material'], base_url('deliverables/D5.1'), 'Temp@1234'); break;
			case 'timesheet_submitted':
				$ok = $this->fms_mailer->timesheet_submitted($mock_ts, 'Jane Smith', [$to]); break;
			case 'timesheets_submitted':
				$mock_many = [];
				foreach([[10, 2025, 52], [11, 2025, 4], [12, 2025, 4]] as $i => $p){
					$mock_many[] = array_merge($mock_ts, ['timesheet_id' => $i + 1, 'month' => $p[0], 'year' => $p[1], 'total_hours' => $p[2]]);
				}
				$ok = $this->fms_mailer->timesheets_submitted($mock_many, 'Jane Smith', [$to]); break;
			case 'timesheet_approved':
				$ok = $this->fms_mailer->timesheet_approved($mock_ts, $to, 'Jane Smith'); break;
			case 'timesheets_approved':
				$mock_many = [];
				foreach([[10, 2025, 52], [11, 2025, 40], [12, 2025, 36]] as $i => $p){
					$mock_many[] = array_merge($mock_ts, ['timesheet_id' => $i + 1, 'month' => $p[0], 'year' => $p[1], 'total_hours' => $p[2]]);
				}
				$ok = $this->fms_mailer->timesheets_approved($mock_many, $to, 'Jane Smith'); break;
			case 'timesheet_rejected':
				$ok = $this->fms_mailer->timesheet_rejected($mock_ts, $to, 'Jane Smith', 'Missing daily breakdown for week 3.'); break;
			case 'expense_approved':
				$ok = $this->fms_mailer->expense_approved($mock_expense, $to, 'Alice Coordinator'); break;
			case 'expense_rejected':
				$ok = $this->fms_mailer->expense_rejected($mock_expense, $to, 'Alice Coordinator', 'Receipt missing for item #3.'); break;
			case 'monthly_report_submitted':
				$ok = $this->fms_mailer->monthly_report_submitted($mock_report, 'Alice Coordinator', [$to]); break;
			case 'monthly_report_approved':
				$ok = $this->fms_mailer->monthly_report_approved($mock_report, $to, 'Alice Coordinator'); break;
			case 'monthly_report_rejected':
				$ok = $this->fms_mailer->monthly_report_rejected($mock_report, $to, 'Alice Coordinator', 'Totals do not match attached invoices.'); break;
			case 'password_reset':
				$ok = $this->fms_mailer->password_reset($to, 'John Doe', 'Temp@9876'); break;
			case 'password_changed':
				$ok = $this->fms_mailer->password_changed($to, 'John Doe'); break;
			default:
				echo json_encode(['success'=>false,'message'=>'Unknown email type.']); return;
		}

		ob_end_clean();
		if($ok){
			echo json_encode(['success'=>true,'message'=>'Test email sent to <strong>' . htmlspecialchars($to) . '</strong>. Please check your inbox.']);
		} else {
			$debug = htmlspecialchars(strip_tags($this->fms_mailer->_last_error));
			$detail = $debug ? '<br><pre style="font-size:11px;margin-top:6px;white-space:pre-wrap;">' . $debug . '</pre>' : '';
			echo json_encode(['success'=>false,'message'=>'Failed to send — SMTP error.' . $detail]);
		}
	}

	// ==================== END EMAIL TESTER ====================

	public function logout(){
		$this->session->sess_destroy();
		redirect('login');
	}

}