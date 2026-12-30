<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Project Deliverables: private deliverable pages (report + materials) inside the FMS.
 *
 * Access is denied by default. A deliverable can be opened only by
 *   - Super Admins (who also manage its files and who may open it), and
 *   - active users a Super Admin listed in deliverable_access for that deliverable.
 * Every page and every file goes through can_open(); files live in assets/deliverables/
 * (deny-all .htaccess, random names without extensions) and are only streamed from here.
 * Deliverable Viewer accounts (role deliverable_viewer) can use nothing else in the FMS:
 * the Fms controller refuses them.
 */
class Deliverables extends CI_Controller {

	const CODE_PATTERN = '/^D[0-9]+(\.[0-9]+){0,2}$/';
	const STORAGE      = 'assets/deliverables/';
	const DENIED       = 'Access Denied: this deliverable does not exist or has not been shared with you.';

	protected $data = array();
	private $uid;
	private $is_sa;

	public function __construct(){
		parent::__construct();
		if(!$this->auth_manager->is_logged_in()){
			// Remember the deliverable page they asked for, to return there after logging in
			$path = trim($this->uri->uri_string(), '/');
			if($this->input->method() === 'get' && preg_match('#^deliverables(/D[0-9]+(\.[0-9]+){0,2})?$#', $path)){
				$this->session->set_userdata('fms_after_login', $path);
			}
			if($this->input->is_ajax_request()){
				$this->json(401, array('ok' => FALSE, 'message' => 'Your session has expired. Log in again.'));
			}
			redirect('login');
		}
		$this->auth_manager->require_login();   // first-login password change still comes first
		$this->load->model('Deliverables_model', 'dlv');
		$this->load->helper('file');
		$this->uid   = (int)$this->session->userdata('fms_user_id');
		$this->is_sa = $this->auth_manager->is_super_admin();
	}

	// ================================================================== pages

	/** The deliverables this user may open (Super Admins: all of them) */
	public function index(){
		$this->data['title'] = 'FMS - Project Deliverables';
		$this->data['ready'] = $this->dlv->ready();
		$this->data['is_sa'] = $this->is_sa;
		$this->data['deliverables'] = array();
		if($this->data['ready']){
			$this->data['deliverables'] = $this->is_sa ? $this->dlv->get_all() : $this->dlv->get_for_user($this->uid);
		}
		$this->data['token'] = $this->token();
		$this->load->view('pages/deliverables', $this->data);
	}

	/** One deliverable: its report and materials, and for Super Admins the management panels */
	public function view($code = ''){
		$deliverable = $this->open_by_code($code);
		$files = $this->dlv->get_files($deliverable['deliverable_id']);

		$this->data['title']       = 'FMS - ' . $deliverable['code'] . ' ' . $deliverable['title'];
		$this->data['deliverable'] = $deliverable;
		$this->data['tree']        = $this->build_tree($files);
		$this->data['is_sa']       = $this->is_sa;
		$this->data['token']       = $this->token();
		$this->data['page_url']    = base_url('deliverables/' . $deliverable['code']);
		if($this->is_sa){
			$this->data['grants']     = $this->dlv->get_grants($deliverable['deliverable_id']);
			$this->data['candidates'] = $this->dlv->users_without_access($deliverable['deliverable_id']);
			$this->data['max_upload'] = $this->max_upload_bytes();
			$this->data['folders']    = $this->folder_list($files);
		}
		$this->fmsm_enhanced->log_activity($this->uid, 'view', 'deliverable', $deliverable['deliverable_id'], 'Opened ' . $deliverable['code']);
		$this->load->view('pages/deliverable', $this->data);
	}

	/** Stream one file (always as a download; the preview fetches the same bytes) */
	public function file($file_id = 0){
		if(!$this->dlv->ready()){
			$this->deny();
		}
		$file = $this->dlv->get_file($file_id);
		if(!$file){
			$this->deny();
		}
		$deliverable = $this->dlv->get_by_id($file['deliverable_id']);
		if(!$deliverable || !$this->can_open($deliverable)){
			$this->deny();
		}
		$path = $this->stored_path($file);
		if(!$path || !is_file($path)){
			show_error('This file is missing on the server. Please tell the System Administrator.', 404);
		}
		$this->send_file($path, basename($file['rel_path']), (int)$file['size']);
	}

	/** The whole deliverable as one ZIP, folders kept */
	public function zip($code = ''){
		$deliverable = $this->open_by_code($code);
		$files = $this->dlv->get_files($deliverable['deliverable_id']);
		if(!$files){
			show_error('This deliverable has no files yet.', 404);
		}
		$this->fmsm_enhanced->log_activity($this->uid, 'download', 'deliverable', $deliverable['deliverable_id'], 'Downloaded ' . $deliverable['code'] . ' as ZIP');
		@set_time_limit(0);
		$root = $this->safe_name($deliverable['code'] . ' ' . $deliverable['title']);

		// Preferred: PHP's ZipArchive builds a standard archive in the private folder, which is sent and then deleted.
		// (Its headers keep non-ASCII file names intact in every unzip tool.)
		$disabled = array_map('trim', explode(',', strtolower((string)ini_get('disable_classes'))));
		if(class_exists('ZipArchive') && !in_array('ziparchive', $disabled, TRUE)){
			$storage = FCPATH . self::STORAGE;
			foreach(glob($storage . 'tmp-*.zip') ?: array() as $old){
				if(filemtime($old) < time() - 3600){
					@unlink($old);   // left over from a build that was interrupted
				}
			}
			$tmp = $storage . 'tmp-' . bin2hex(random_bytes(8)) . '.zip';
			$zip = new ZipArchive();
			if($zip->open($tmp, ZipArchive::CREATE | ZipArchive::EXCL) === TRUE){
				foreach($files as $f){
					$path = $this->stored_path($f);
					if($path && is_file($path)){
						$zip->addFile($path, $root . '/' . $f['rel_path']);
						$zip->setCompressionName($root . '/' . $f['rel_path'], ZipArchive::CM_STORE);
					}
				}
				if(@$zip->close() && is_file($tmp)){
					register_shutdown_function(function() use ($tmp){ @unlink($tmp); });
					$this->send_file($tmp, $root . '.zip', filesize($tmp), 'application/zip');
				}
			}
			@unlink($tmp);   // could not be built (e.g. disk full): stream it instead
		}

		// Fallback: ZipStream 3 (bundled with PhpSpreadsheet) streams the archive as it is built, without a temporary file
		if(PHP_VERSION_ID < 80100){
			show_error('Downloading everything as one ZIP needs the PHP zip extension or PHP 8.1 on the server. Download the files one by one instead.', 501);
		}
		require_once FCPATH . 'vendor/autoload.php';
		while(ob_get_level() > 0){
			ob_end_clean();
		}
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: private, no-store');
		$zip = new \ZipStream\ZipStream(
			\ZipStream\OperationMode::NORMAL, '', NULL,
			\ZipStream\CompressionMethod::STORE, 6, TRUE, TRUE,
			TRUE, NULL, $root . '.zip', 'attachment', 'application/zip', TRUE
		);
		foreach($files as $f){
			$path = $this->stored_path($f);
			if($path && is_file($path)){
				$zip->addFileFromPath($root . '/' . $f['rel_path'], $path);
			}
		}
		$zip->finish();
		exit;
	}

	// ================================================================== Super Admin: files

	/** Upload one file (the page sends a folder one file at a time). JSON. */
	public function upload(){
		$this->require_sa_post(TRUE);
		$deliverable = $this->dlv->get_by_id($this->input->post('deliverable_id'));
		if(!$deliverable){
			$this->json(404, array('ok' => FALSE, 'message' => 'Deliverable not found.'));
		}
		$rel_path = $this->clean_rel_path($this->input->post('rel_path', FALSE));
		if($rel_path === NULL){
			$this->json(400, array('ok' => FALSE, 'message' => 'Invalid file name or folder.'));
		}
		$upload = $_FILES['file'] ?? NULL;
		if(!$upload || !isset($upload['error']) || is_array($upload['error'])){
			$this->json(400, array('ok' => FALSE, 'message' => 'No file was received.'));
		}
		if($upload['error'] !== UPLOAD_ERR_OK){
			$too_big = in_array($upload['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), TRUE);
			$this->json(400, array('ok' => FALSE, 'message' => $too_big
				? 'The file is larger than the server accepts (' . $this->human_size($this->max_upload_bytes()) . ').'
				: 'The upload failed (error ' . (int)$upload['error'] . '). Please try again.'));
		}
		if(!is_uploaded_file($upload['tmp_name'])){
			$this->json(400, array('ok' => FALSE, 'message' => 'No file was received.'));
		}

		$existing = $this->dlv->get_file_by_path($deliverable['deliverable_id'], $rel_path);
		if($existing && $this->input->post('replace') !== '1'){
			$this->json(200, array('ok' => TRUE, 'status' => 'skipped', 'path' => $rel_path));
		}

		$dir = FCPATH . self::STORAGE . (int)$deliverable['deliverable_id'];
		if(!is_dir($dir) && !@mkdir($dir, 0755, TRUE)){
			$this->json(500, array('ok' => FALSE, 'message' => 'The storage folder could not be created on the server.'));
		}
		$stored = bin2hex(random_bytes(16));
		if(!move_uploaded_file($upload['tmp_name'], $dir . '/' . $stored)){
			$this->json(500, array('ok' => FALSE, 'message' => 'The file could not be saved on the server.'));
		}
		@chmod($dir . '/' . $stored, 0644);
		$row = array(
			'stored_name' => $stored,
			'size'        => filesize($dir . '/' . $stored),
			'sha256'      => hash_file('sha256', $dir . '/' . $stored),
			'uploaded_by' => $this->uid,
			'uploaded_at' => date('Y-m-d H:i:s'),
		);
		if($existing){
			$saved = $this->dlv->replace_file($existing['file_id'], $row);
			if($saved){
				$this->remove_stored($existing);
			}
			$status = 'replaced';
		} else {
			$saved = $this->dlv->add_file($row + array('deliverable_id' => (int)$deliverable['deliverable_id'], 'rel_path' => $rel_path));
			$status = 'added';
		}
		if(!$saved){
			@unlink($dir . '/' . $stored);
			$this->json(500, array('ok' => FALSE, 'message' => 'The file could not be recorded.'));
		}
		$this->dlv->touch($deliverable['deliverable_id']);
		$this->fmsm_enhanced->log_activity($this->uid, 'upload', 'deliverable', $deliverable['deliverable_id'], ucfirst($status) . ' ' . $deliverable['code'] . ': ' . $rel_path);
		$this->json(200, array('ok' => TRUE, 'status' => $status, 'path' => $rel_path));
	}

	/** Delete one file, or a folder with everything in it */
	public function deleteFiles(){
		$this->require_sa_post();
		$deliverable = $this->dlv->get_by_id($this->input->post('deliverable_id'));
		if(!$deliverable){
			show_error('Deliverable not found.', 404);
		}
		$targets = array();
		if($this->input->post('file_id')){
			$file = $this->dlv->get_file($this->input->post('file_id'));
			if($file && (int)$file['deliverable_id'] === (int)$deliverable['deliverable_id']){
				$targets[] = $file;
			}
			$what = $file ? $file['rel_path'] : '';
		} else {
			$folder = $this->clean_rel_path($this->input->post('folder', FALSE));
			$targets = $folder === NULL ? array() : $this->dlv->get_files_in_folder($deliverable['deliverable_id'], $folder);
			$what = (string)$folder . '/';
		}
		$deleted = 0;
		foreach($targets as $file){
			if($this->dlv->delete_file($file['file_id'])){
				$this->remove_stored($file);
				$deleted++;
			}
		}
		if($deleted){
			$this->dlv->touch($deliverable['deliverable_id']);
			$this->fmsm_enhanced->log_activity($this->uid, 'delete', 'deliverable', $deliverable['deliverable_id'], 'Deleted ' . $deleted . ' file(s) of ' . $deliverable['code'] . ': ' . $what);
			$this->session->set_flashdata('success', $deleted === 1 ? '1 file deleted.' : $deleted . ' files deleted.');
		} else {
			$this->session->set_flashdata('error', 'Nothing was deleted.');
		}
		redirect('deliverables/' . $deliverable['code']);
	}

	/** Create a deliverable page, or change its title and description */
	public function save(){
		$this->require_sa_post();
		$id          = (int)$this->input->post('deliverable_id');
		$code        = strtoupper(trim((string)$this->input->post('code')));
		$title       = trim(preg_replace('/\s+/u', ' ', (string)$this->input->post('title')));
		$description = trim((string)$this->input->post('description'));

		$deliverable = $id ? $this->dlv->get_by_id($id) : NULL;
		if($id && !$deliverable){
			show_error('Deliverable not found.', 404);
		}
		$error = NULL;
		if($title === '' || strlen($title) > 255){
			$error = 'Please enter a title (at most 255 characters).';
		} elseif(strlen($description) > 2000){
			$error = 'The description can have at most 2000 characters.';
		} elseif(!$id && !preg_match(self::CODE_PATTERN, $code)){
			$error = 'The deliverable number must look like D5.1.';
		} elseif(!$id && $this->dlv->get_by_code($code)){
			$error = $code . ' already exists.';
		}
		if($error){
			$this->session->set_flashdata('error', $error);
			redirect($id ? 'deliverables/' . $deliverable['code'] : 'deliverables');
		}
		if($id){
			$this->dlv->update($id, array('title' => $title, 'description' => $description === '' ? NULL : $description));
			$this->fmsm_enhanced->log_activity($this->uid, 'update', 'deliverable', $id, 'Edited the details of ' . $deliverable['code']);
			$this->session->set_flashdata('success', 'Details saved.');
			redirect('deliverables/' . $deliverable['code']);
		}
		$new_id = $this->dlv->create(array('code' => $code, 'title' => $title, 'description' => $description === '' ? NULL : $description, 'created_by' => $this->uid));
		$this->fmsm_enhanced->log_activity($this->uid, 'create', 'deliverable', $new_id, 'Created ' . $code);
		$this->session->set_flashdata('success', $code . ' created. Nobody but Super Admins can open it until you give someone access.');
		redirect('deliverables/' . $code);
	}

	// ================================================================== Super Admin: access

	/** Give an existing FMS user access to this deliverable (read only) */
	public function grant(){
		$this->require_sa_post();
		$deliverable = $this->dlv->get_by_id($this->input->post('deliverable_id'));
		if(!$deliverable){
			show_error('Deliverable not found.', 404);
		}
		$user = $this->dlv->get_user($this->input->post('user_id'));
		if(!$user || $user['status'] !== 'active' || $user['role_name'] === Auth_manager::ROLE_SUPER_ADMIN){
			$this->session->set_flashdata('error', 'Choose an active user who is not a Super Admin.');
			redirect('deliverables/' . $deliverable['code']);
		}
		$this->dlv->grant($deliverable['deliverable_id'], $user['user_id'], $this->uid);
		$name = trim($user['first_name'] . ' ' . $user['last_name']);
		$this->fmsm_enhanced->log_activity($this->uid, 'grant', 'deliverable', $deliverable['deliverable_id'], 'Gave ' . $name . ' (user ' . $user['user_id'] . ') access to ' . $deliverable['code']);
		$sent = $this->input->post('notify') === '1'
			? $this->fms_mailer->deliverable_shared($user['email'], $name, $deliverable, base_url('deliverables/' . $deliverable['code']))
			: FALSE;
		$this->session->set_flashdata('success', htmlspecialchars($name) . ' can now open ' . htmlspecialchars($deliverable['code']) . ' (view and download only).' . ($sent ? ' An email with the link was sent.' : ''));
		redirect('deliverables/' . $deliverable['code']);
	}

	/** Create a Deliverable Viewer account for someone outside the FMS and give it this deliverable */
	public function createViewer(){
		$this->require_sa_post();
		$deliverable = $this->dlv->get_by_id($this->input->post('deliverable_id'));
		if(!$deliverable){
			show_error('Deliverable not found.', 404);
		}
		$back = 'deliverables/' . $deliverable['code'];
		$clean = function($field, $max){
			$value = trim(preg_replace('/\s+/u', ' ', (string)$this->input->post($field)));
			return ($value === '' || strlen($value) > $max || preg_match('/[<>"]/', $value)) ? NULL : $value;
		};
		$first = $clean('first_name', 100);
		$last  = $clean('last_name', 100);
		$org   = $clean('organisation', 100);
		$email = strtolower(trim((string)$this->input->post('email')));
		$error = NULL;
		if(!$first || !$last){
			$error = 'Please enter a first and last name.';
		} elseif(!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255){
			$error = 'Please enter a valid email address.';
		} elseif($this->fmsm_enhanced->email_in_use($email)){
			$error = 'This email already has an FMS account. Choose that person under "Give access to an existing FMS user" instead.';
		}
		$role_id = $this->dlv->viewer_role_id();
		if(!$error && !$role_id){
			$error = 'The Deliverable Viewer role is missing: apply Part 4 of db/database_update.sql first.';
		}
		if($error){
			$this->session->set_flashdata('error', $error);
			redirect($back);
		}

		$tmp_pass = $this->temporary_password();
		$user_id = $this->fmsm_enhanced->create_user(array(
			'email'                 => $email,
			'password'              => sha1($tmp_pass),
			'role_id'               => $role_id,
			'status'                => 'active',
			'force_password_change' => 1,
		), array(
			'first_name' => $first,
			'last_name'  => $last,
			'email'      => $email,
			'department' => $org,
			'partner_id' => NULL,
			'status'     => 'active',
		));
		if(!$user_id){
			$this->session->set_flashdata('error', 'The account could not be created. Please try again.');
			redirect($back);
		}
		$this->dlv->grant($deliverable['deliverable_id'], $user_id, $this->uid);
		$name = $first . ' ' . $last;
		$this->fmsm_enhanced->log_activity($this->uid, 'create', 'user', $user_id, 'Created Deliverable Viewer account for ' . $name . ' with access to ' . $deliverable['code']);

		$url = base_url('deliverables/' . $deliverable['code']);
		if($this->fms_mailer->deliverable_shared($email, $name, $deliverable, $url, $tmp_pass)){
			$this->session->set_flashdata('success', 'Account created for ' . htmlspecialchars($name) . '. The link and a temporary password were emailed to ' . htmlspecialchars($email) . '.');
		} else {
			// Shown once, to the Super Admin only, so the password can be passed on another way
			$this->session->set_flashdata('success', 'Account created for ' . htmlspecialchars($name) . '. The email could not be sent: give ' . htmlspecialchars($email)
				. ' the link and this temporary password yourself: <strong>' . htmlspecialchars($tmp_pass) . '</strong> (it must be changed at first login).');
		}
		redirect($back);
	}

	/** Remove one person's access to this deliverable (nothing else about their account changes) */
	public function revoke(){
		$this->require_sa_post();
		$deliverable = $this->dlv->get_by_id($this->input->post('deliverable_id'));
		if(!$deliverable){
			show_error('Deliverable not found.', 404);
		}
		$user = $this->dlv->get_user($this->input->post('user_id'));
		if($user && $this->dlv->revoke($deliverable['deliverable_id'], $user['user_id'])){
			$name = trim($user['first_name'] . ' ' . $user['last_name']);
			$this->fmsm_enhanced->log_activity($this->uid, 'revoke', 'deliverable', $deliverable['deliverable_id'], 'Removed access of ' . $name . ' (user ' . $user['user_id'] . ') to ' . $deliverable['code']);
			$this->session->set_flashdata('success', htmlspecialchars($name) . ' can no longer open ' . htmlspecialchars($deliverable['code']) . '.');
		} else {
			$this->session->set_flashdata('error', 'That person did not have access.');
		}
		redirect('deliverables/' . $deliverable['code']);
	}

	/** Suspend or reactivate a Deliverable Viewer account (other accounts: Users page) */
	public function accountStatus(){
		$this->require_sa_post();
		$deliverable = $this->dlv->get_by_id($this->input->post('deliverable_id'));
		$user        = $this->dlv->get_user($this->input->post('user_id'));
		$status      = $this->input->post('status');
		if(!$deliverable || !$user || $user['role_name'] !== Auth_manager::ROLE_DELIVERABLE_VIEWER || !in_array($status, array('active', 'suspended'), TRUE)){
			show_error('Only Deliverable Viewer accounts can be suspended here.', 400);
		}
		$this->dlv->set_account_status($user, $status);
		$name = trim($user['first_name'] . ' ' . $user['last_name']);
		$this->fmsm_enhanced->log_activity($this->uid, $status === 'active' ? 'activate' : 'suspend', 'user', $user['user_id'], ($status === 'active' ? 'Reactivated' : 'Suspended') . ' Deliverable Viewer ' . $name);
		$this->session->set_flashdata('success', htmlspecialchars($name) . ($status === 'active' ? '\'s account is active again.' : '\'s account is suspended: it cannot open anything until reactivated.'));
		redirect('deliverables/' . $deliverable['code']);
	}

	/**
	 * A new password for a reviewer (Deliverable Viewer) account listed on this deliverable, as JSON.
	 * The shared reviewer account keeps it (no change asked at sign-in); a personal account must
	 * choose its own at its next sign-in. Nothing is emailed: the Super Admin passes it on.
	 * The password is never stored in the session or logged.
	 */
	public function viewerPassword(){
		$this->require_sa_post(TRUE);
		$deliverable = $this->dlv->get_by_id($this->input->post('deliverable_id'));
		$user        = $this->dlv->get_user($this->input->post('user_id'));
		if(!$deliverable || !$user || $user['role_name'] !== Auth_manager::ROLE_DELIVERABLE_VIEWER
			|| !$this->dlv->is_granted($deliverable['deliverable_id'], $user['user_id'])){
			$this->json(400, array('ok' => FALSE, 'message' => 'Only a reviewer account listed on this deliverable can get a new password here.'));
		}
		$password = (string)$this->input->post('password');
		$problem  = $this->password_problem($password);
		if($problem){
			$this->json(422, array('ok' => FALSE, 'message' => $problem));
		}
		$shared = $this->fmsm_enhanced->is_password_locked($user['user_id']);
		if(!$this->dlv->set_password($user['user_id'], sha1($password), !$shared)){
			$this->json(500, array('ok' => FALSE, 'message' => 'The password could not be saved. Please try again.'));
		}
		$name = trim($user['first_name'] . ' ' . $user['last_name']);
		$this->fmsm_enhanced->log_activity($this->uid, 'password', 'user', $user['user_id'],
			'Set a new password for Deliverable Viewer ' . $name . ($shared ? ' (shared reviewer account)' : ' (must change it at next sign-in)'));
		$this->json(200, array(
			'ok'      => TRUE,
			'shared'  => $shared,
			'message' => $shared
				? 'Password changed. The old one no longer works: give the new one to every reviewer.'
				: 'Password changed. Give it to ' . $name . ': they will choose their own at their next sign-in.',
		));
	}

	/** Why a password is not strong enough, or NULL. Same rule as the window on the deliverable page. */
	private function password_problem($p){
		if(strlen($p) < 12 || strlen($p) > 64){
			return 'Use 12 to 64 characters.';
		}
		if(preg_match('/[^\x21-\x7E]/', $p)){
			return 'Use letters, digits and symbols only: no spaces or accented letters.';
		}
		// The sign-in form filters what is typed (XSS clean), which could change these
		if(preg_match('/[<>%&"\'\\\\]/', $p)){
			return 'These characters cannot be used: < > % & " \' \\';
		}
		if(!preg_match('/[a-z]/', $p) || !preg_match('/[A-Z]/', $p) || !preg_match('/[0-9]/', $p) || !preg_match('/[^A-Za-z0-9]/', $p)){
			return 'Mix upper- and lower-case letters, digits and at least one symbol.';
		}
		return NULL;
	}

	// ================================================================== access helpers

	/** Super Admins open everything; anyone else only what was shared with them while their account is active */
	private function can_open($deliverable){
		if($this->is_sa){
			return TRUE;
		}
		return $this->dlv->has_access($deliverable['deliverable_id'], $this->uid);
	}

	/** The deliverable for a page/ZIP request, or a 403/404 page. Unknown and not-shared look the same to non-admins. */
	private function open_by_code($code){
		if(!$this->dlv->ready()){
			if($this->is_sa){
				show_error('Project Deliverables are not set up yet: apply Part 4 of db/database_update.sql.', 503, 'Not set up yet');
			}
			$this->deny();
		}
		$deliverable = preg_match(self::CODE_PATTERN, (string)$code) ? $this->dlv->get_by_code($code) : NULL;
		if(!$deliverable){
			$this->is_sa ? show_404() : $this->deny();
		}
		if(!$this->can_open($deliverable)){
			$this->fmsm_enhanced->log_activity($this->uid, 'denied', 'deliverable', $deliverable['deliverable_id'], 'Refused access to ' . $deliverable['code']);
			$this->deny();
		}
		return $deliverable;
	}

	private function deny(){
		show_error(self::DENIED, 403, 'Access Denied');
	}

	/** Super Admin only, POST only, with this session's form token */
	private function require_sa_post($as_json = FALSE){
		$fail = function($status, $message) use ($as_json){
			if($as_json){
				$this->json($status, array('ok' => FALSE, 'message' => $message));
			}
			show_error($message, $status);
		};
		if(!$this->is_sa){
			$fail(403, 'Access Denied: only a Super Admin can manage deliverables.');
		}
		if($this->input->method() !== 'post'){
			$fail(405, 'This action needs a form submission.');
		}
		$sent = (string)$this->input->post('token');
		$mine = (string)$this->session->userdata('fms_dlv_token');
		if($mine === '' || !hash_equals($mine, $sent)){
			$fail(403, 'The form has expired. Reload the page and try again.');
		}
		if(!$this->dlv->ready()){
			$fail(503, 'Project Deliverables are not set up yet: apply Part 4 of db/database_update.sql.');
		}
	}

	private function token(){
		$token = $this->session->userdata('fms_dlv_token');
		if(!$token){
			$token = bin2hex(random_bytes(16));
			$this->session->set_userdata('fms_dlv_token', $token);
		}
		return $token;
	}

	// ================================================================== file helpers

	/** "Materials/Folder/file.pdf" checked: no empty, "." or ".." parts, no control characters, no server scripts */
	private function clean_rel_path($path){
		$path = trim(str_replace('\\', '/', (string)$path), '/ ');
		$path = preg_replace('#/+#', '/', $path);
		if($path === '' || strlen($path) > 500 || !preg_match('//u', $path) || preg_match('/[\x00-\x1f\x7f]/', $path)){
			return NULL;
		}
		foreach(explode('/', $path) as $part){
			if(trim($part) === '' || $part === '.' || $part === '..' || strlen($part) > 255){
				return NULL;
			}
		}
		if(preg_match('/(\.(php[0-9]?|phtml|phar|pht|phps)|^\.ht[a-z]*)$/i', basename($path))){
			return NULL;
		}
		return $path;
	}

	private function stored_path($file){
		if(!preg_match('/^[a-f0-9]{32}$/', (string)$file['stored_name'])){
			return NULL;
		}
		return FCPATH . self::STORAGE . (int)$file['deliverable_id'] . '/' . $file['stored_name'];
	}

	private function remove_stored($file){
		$path = $this->stored_path($file);
		if($path && is_file($path)){
			@unlink($path);
		}
	}

	private function send_file($path, $name, $size, $mime = NULL){
		while(ob_get_level() > 0){
			ob_end_clean();
		}
		$mime  = $mime ?: (get_mime_by_extension($name) ?: 'application/octet-stream');
		$ascii = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
		header('Content-Type: ' . $mime);
		header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
		header('Content-Length: ' . filesize($path));
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: private, no-store');
		$fp = fopen($path, 'rb');
		while(!feof($fp)){
			echo fread($fp, 1048576);
			flush();
		}
		fclose($fp);
		exit;
	}

	/** Files grouped into folders: report files sit at the top, materials below */
	private function build_tree($files){
		$root = array('path' => '', 'folders' => array(), 'files' => array(), 'count' => 0, 'size' => 0);
		foreach($files as $f){
			$parts = explode('/', $f['rel_path']);
			$f['name'] = array_pop($parts);
			$node =& $root;
			$node['count']++;
			$node['size'] += (int)$f['size'];
			$path = '';
			foreach($parts as $part){
				$path = $path === '' ? $part : $path . '/' . $part;
				if(!isset($node['folders'][$part])){
					$node['folders'][$part] = array('path' => $path, 'folders' => array(), 'files' => array(), 'count' => 0, 'size' => 0);
				}
				$node =& $node['folders'][$part];
				$node['count']++;
				$node['size'] += (int)$f['size'];
			}
			$node['files'][] = $f;
			unset($node);
		}
		$this->sort_tree($root);
		return $root;
	}

	private function sort_tree(&$node){
		uksort($node['folders'], 'strnatcasecmp');
		usort($node['files'], function($a, $b){ return strnatcasecmp($a['name'], $b['name']); });
		foreach($node['folders'] as &$child){
			$this->sort_tree($child);
		}
		unset($child);
	}

	/** Every folder path, for the upload target list */
	private function folder_list($files){
		$folders = array();
		foreach($files as $f){
			$parts = explode('/', $f['rel_path']);
			array_pop($parts);
			$path = '';
			foreach($parts as $part){
				$path = $path === '' ? $part : $path . '/' . $part;
				$folders[$path] = TRUE;
			}
		}
		$folders = array_keys($folders);
		natcasesort($folders);
		return array_values($folders);
	}

	private function safe_name($name){
		return trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/', '_', $name)) ?: 'deliverable';
	}

	private function max_upload_bytes(){
		$bytes = function($value){
			$value = trim((string)$value);
			$n = (float)$value;
			switch(strtolower(substr($value, -1))){
				case 'g': $n *= 1024;
				case 'm': $n *= 1024;
				case 'k': $n *= 1024;
			}
			return (int)$n;
		};
		$limits = array_filter(array($bytes(ini_get('upload_max_filesize')), $bytes(ini_get('post_max_size')) - 65536), function($n){ return $n > 0; });
		return $limits ? min($limits) : 0;
	}

	private function human_size($bytes){
		$units = array('B', 'KB', 'MB', 'GB');
		$i = 0;
		while($bytes >= 1024 && $i < 3){
			$bytes /= 1024;
			$i++;
		}
		return round($bytes, $i ? 1 : 0) . ' ' . $units[$i];
	}

	private function temporary_password(){
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789@#!';
		$pass  = '';
		for($i = 0; $i < 12; $i++){
			$pass .= $chars[random_int(0, strlen($chars) - 1)];
		}
		return $pass;
	}

	private function json($status, $payload){
		$this->output->set_status_header($status)
			->set_content_type('application/json')
			->set_output(json_encode($payload))
			->_display();
		exit;
	}
}
