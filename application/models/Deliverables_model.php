<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Project Deliverables: deliverable pages, their files and who may open them.
 * Tables come from Part 4 of db/database_update.sql; until it is applied, ready() is FALSE
 * and nobody but a Super Admin (who sees a set-up notice) gets anywhere.
 */
class Deliverables_model extends CI_Model {

	const VIEWER_ROLE = 'deliverable_viewer';

	private $ready = NULL;

	public function ready(){
		if($this->ready === NULL){
			$this->ready = $this->db->table_exists('deliverables')
				&& $this->db->table_exists('deliverable_files')
				&& $this->db->table_exists('deliverable_access')
				&& $this->viewer_role_id() !== NULL;
		}
		return $this->ready;
	}

	public function viewer_role_id(){
		$row = $this->db->select('role_id')->where('role_name', self::VIEWER_ROLE)->get('roles')->row_array();
		return $row ? (int)$row['role_id'] : NULL;
	}

	// ------------------------------------------------------------------ deliverables

	/** All deliverables with their file count and size (Super Admin list) */
	public function get_all(){
		return $this->db->select('d.*, COUNT(f.file_id) AS file_count, COALESCE(SUM(f.size), 0) AS total_size, MAX(f.uploaded_at) AS last_upload')
			->from('deliverables d')
			->join('deliverable_files f', 'f.deliverable_id = d.deliverable_id', 'left')
			->group_by('d.deliverable_id')
			->order_by('d.code', 'ASC')
			->get()->result_array();
	}

	/** Only the deliverables shared with this (active) user */
	public function get_for_user($user_id){
		return $this->db->select('d.*, COUNT(f.file_id) AS file_count, COALESCE(SUM(f.size), 0) AS total_size, MAX(f.uploaded_at) AS last_upload')
			->from('deliverables d')
			->join('deliverable_access a', 'a.deliverable_id = d.deliverable_id', 'inner')
			->join('users u', 'u.user_id = a.user_id', 'inner')
			->join('deliverable_files f', 'f.deliverable_id = d.deliverable_id', 'left')
			->where('a.user_id', (int)$user_id)
			->where('u.status', 'active')
			->group_by('d.deliverable_id')
			->order_by('d.code', 'ASC')
			->get()->result_array();
	}

	public function get_by_code($code){
		return $this->db->where('code', $code)->get('deliverables')->row_array();
	}

	public function get_by_id($deliverable_id){
		return $this->db->where('deliverable_id', (int)$deliverable_id)->get('deliverables')->row_array();
	}

	public function create($data){
		return $this->db->insert('deliverables', $data) ? (int)$this->db->insert_id() : FALSE;
	}

	public function update($deliverable_id, $data){
		return $this->db->where('deliverable_id', (int)$deliverable_id)->update('deliverables', $data);
	}

	public function touch($deliverable_id){
		$this->db->set('updated_at', 'CURRENT_TIMESTAMP', FALSE)->where('deliverable_id', (int)$deliverable_id)->update('deliverables');
	}

	/** Number of deliverables the user can open (for the menu) */
	public function count_for_user($user_id){
		return (int)$this->db->from('deliverable_access a')
			->join('users u', 'u.user_id = a.user_id', 'inner')
			->where('a.user_id', (int)$user_id)
			->where('u.status', 'active')
			->count_all_results();
	}

	// ------------------------------------------------------------------ access

	/** TRUE only if this active user has been given this deliverable */
	public function has_access($deliverable_id, $user_id){
		return $this->db->from('deliverable_access a')
			->join('users u', 'u.user_id = a.user_id', 'inner')
			->where('a.deliverable_id', (int)$deliverable_id)
			->where('a.user_id', (int)$user_id)
			->where('u.status', 'active')
			->count_all_results() > 0;
	}

	/** Everyone given this deliverable, with their account details */
	public function get_grants($deliverable_id){
		$locked = $this->db->field_exists('password_locked', 'users') ? 'u.password_locked' : '0 AS password_locked';
		return $this->db->select("a.user_id, a.granted_at, u.email, u.status, u.last_login, $locked, r.role_name,
				s.first_name, s.last_name, s.department, p.name AS partner_name,
				gs.first_name AS granted_by_first, gs.last_name AS granted_by_last")
			->from('deliverable_access a')
			->join('users u', 'u.user_id = a.user_id', 'inner')
			->join('staff s', 's.staff_id = u.staff_id', 'inner')
			->join('roles r', 'r.role_id = u.role_id', 'left')
			->join('partners p', 'p.partner_id = s.partner_id', 'left')
			->join('users gu', 'gu.user_id = a.granted_by', 'left')
			->join('staff gs', 'gs.staff_id = gu.staff_id', 'left')
			->where('a.deliverable_id', (int)$deliverable_id)
			->order_by('s.first_name', 'ASC')
			->get()->result_array();
	}

	/** Whether this person is listed on this deliverable (whatever their account status) */
	public function is_granted($deliverable_id, $user_id){
		return $this->db->where('deliverable_id', (int)$deliverable_id)->where('user_id', (int)$user_id)
			->count_all_results('deliverable_access') > 0;
	}

	/** A new password set by a Super Admin (SHA1, as at sign-in); clears any sign-in lock */
	public function set_password($user_id, $sha1, $must_change){
		return $this->db->where('user_id', (int)$user_id)->update('users', array(
			'password'              => $sha1,
			'force_password_change' => $must_change ? 1 : 0,
			'login_attempts'        => 0,
			'locked_until'          => NULL,
		));
	}

	public function grant($deliverable_id, $user_id, $granted_by){
		if($this->db->where('deliverable_id', (int)$deliverable_id)->where('user_id', (int)$user_id)->count_all_results('deliverable_access') > 0){
			return TRUE;
		}
		return $this->db->insert('deliverable_access', array(
			'deliverable_id' => (int)$deliverable_id,
			'user_id'        => (int)$user_id,
			'granted_by'     => (int)$granted_by,
		));
	}

	public function revoke($deliverable_id, $user_id){
		$this->db->where('deliverable_id', (int)$deliverable_id)->where('user_id', (int)$user_id)->delete('deliverable_access');
		return $this->db->affected_rows() > 0;
	}

	/** Active FMS users who could be given this deliverable (not Super Admins, not already listed) */
	public function users_without_access($deliverable_id){
		return $this->db->select('u.user_id, u.email, r.role_name, s.first_name, s.last_name, p.short_name AS partner_short_name, p.name AS partner_name')
			->from('users u')
			->join('staff s', 's.staff_id = u.staff_id', 'inner')
			->join('roles r', 'r.role_id = u.role_id', 'left')
			->join('partners p', 'p.partner_id = s.partner_id', 'left')
			->where('u.status', 'active')
			->where("(r.role_name IS NULL OR r.role_name <> 'super_admin')", NULL, FALSE)
			->where('u.user_id NOT IN (SELECT user_id FROM deliverable_access WHERE deliverable_id = ' . (int)$deliverable_id . ')', NULL, FALSE)
			->order_by('s.first_name', 'ASC')
			->get()->result_array();
	}

	/** A user row with its role name, or NULL */
	public function get_user($user_id){
		return $this->db->select('u.user_id, u.email, u.status, u.staff_id, r.role_name, s.first_name, s.last_name')
			->from('users u')
			->join('staff s', 's.staff_id = u.staff_id', 'inner')
			->join('roles r', 'r.role_id = u.role_id', 'left')
			->where('u.user_id', (int)$user_id)
			->get()->row_array();
	}

	/** Suspend or reactivate a Deliverable Viewer account (its staff record follows) */
	public function set_account_status($user, $status){
		$this->db->trans_start();
		$this->db->where('user_id', (int)$user['user_id'])->update('users', array('status' => $status));
		$this->db->where('staff_id', (int)$user['staff_id'])->update('staff', array('status' => $status === 'active' ? 'active' : 'inactive'));
		$this->db->trans_complete();
		return $this->db->trans_status();
	}

	// ------------------------------------------------------------------ files

	public function get_files($deliverable_id){
		return $this->db->where('deliverable_id', (int)$deliverable_id)
			->order_by('rel_path', 'ASC')
			->get('deliverable_files')->result_array();
	}

	public function get_file($file_id){
		return $this->db->where('file_id', (int)$file_id)->get('deliverable_files')->row_array();
	}

	public function get_file_by_path($deliverable_id, $rel_path){
		return $this->db->where('deliverable_id', (int)$deliverable_id)->where('rel_path', $rel_path)->get('deliverable_files')->row_array();
	}

	public function add_file($data){
		return $this->db->insert('deliverable_files', $data) ? (int)$this->db->insert_id() : FALSE;
	}

	public function replace_file($file_id, $data){
		return $this->db->where('file_id', (int)$file_id)->update('deliverable_files', $data);
	}

	public function delete_file($file_id){
		return $this->db->where('file_id', (int)$file_id)->delete('deliverable_files');
	}

	/** Files of one folder and everything below it */
	public function get_files_in_folder($deliverable_id, $folder){
		$prefix = $this->db->escape_like_str(rtrim($folder, '/') . '/');
		return $this->db->where('deliverable_id', (int)$deliverable_id)
			->where("rel_path LIKE '" . $prefix . "%' ESCAPE '!'", NULL, FALSE)
			->get('deliverable_files')->result_array();
	}
}
