<?php
defined('BASEPATH') OR exit('No direct script access allowed');

if ( ! function_exists('asset_url'))
{
	/**
	 * URL of a file in assets/ with its change time added (?v=...).
	 *
	 * Browsers may then keep the file in their cache for a long time:
	 * when the file changes, the URL changes too and they fetch the new one.
	 *
	 * @param	string	$path	path inside assets/, e.g. 'vendor/js/menu.js'
	 * @return	string
	 */
	function asset_url($path)
	{
		$url = base_url().'assets/'.$path;
		$mtime = @filemtime(FCPATH.'assets/'.$path);
		return $mtime ? $url.'?v='.$mtime : $url;
	}
}
