<?php if (!defined('SITE')) exit('No direct script access allowed');

class upgrade_230
{
	var $error;
	var $messages;
	var $version = '2.3.0';

	function upgrade()
	{
		$OBJ =& get_instance();
		
		// as in 2.2.0: passwords are stored with password_hash(), which needs more than 32 chars
		$OBJ->access->db_ensure_password_column_length();
		
		// the table of the login attempts and the time of a session (2.3.0)
		$OBJ->access->ensure_security_schema();
		
		$OBJ->db->updateArray(PX.'settings', array('version' => '2.3.0'), "adm_id = '1'");
	}
}
