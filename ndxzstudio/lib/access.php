<?php if (!defined('SITE')) exit('No direct script access allowed');

/**
* Access class
*
* User authentications
* 
* @version 1.0
* @author Vaska 
*/
#[AllowDynamicProperties]
class Access 
{
	public $settings		= array();
	public $prefs			= array();
	public $user_settings	= array();
	public $salt			= 'widewhitespace';
	public $password_column_ok;
	
	public function __construct()
	{
		
	}
	
	/**
	* User logout 
	*
	* @param void
	* @return mixed
	*/
	public function logout()
	{
		$OBJ =& get_instance();
		
		// end the session on the server too: a copy of the cookie is of no use afterwards
		if (isset($_COOKIE['ndxz_access']) && preg_match('/^[a-f0-9]{64}$/', (string) $_COOKIE['ndxz_access']))
		{
			$OBJ->db->updateRecord("UPDATE ".PX."users SET user_hash = '' 
				WHERE user_hash = " . $OBJ->db->escape(ndxz_login_token_hash((string) $_COOKIE['ndxz_access'])));
		}
		
		setcookie('ndxz_hash', '', ndxz_auth_cookie_options(time() - 3600));
		setcookie('ndxz_access', '', ndxz_auth_cookie_options(time() - 3600));
		
		$self = (dirname($_SERVER['PHP_SELF']) == '/') ? '' : dirname($_SERVER['PHP_SELF']);
		header('Location: ' . $self . '/');
		exit;
	}

	/**
	* Returns settings array or error
	*
	* @param void
	* @return mixed
	*/
	public function settings()
	{
		$OBJ =& get_instance();
		
		$adm['adm_id'] = 1;
		
		$this->settings = $OBJ->db->selectArray(PX.'settings', $adm, 'record');
		$OBJ->vars->site = unserialize($this->settings['site_vars'], array('allowed_classes' => false));
		$OBJ->vars->settings = $this->settings;
			
		if (!$this->settings) show_error('error finding settings');
	}
	
	/**
	* Returns user preferences array or error
	*
	* @param void
	* @return mixed
	*/
	public function checkLogin()
	{
		$OBJ =& get_instance();
	
		// if logging out
		if (isset($_POST['logout'])) $this->logout();
		
		// looking for password reset query string
		if (isset($_GET['key']) && isset($_GET['id']))
		{	
			$id = (int) $_GET['id'];
			$key = (string) $_GET['key'];
			
			if (($id > 0) && preg_match('/^[a-f0-9]{64}$/', $key))
			{
				// get user id record
				$rs = $OBJ->db->fetchRecord("SELECT ID, email, userid, password, user_hash 
					FROM ".PX."users 
					WHERE ID = '" . $id . "'");
				
				$this->ensure_security_schema();
				$time = ($this->session_time_column) ? $OBJ->db->getCount("SELECT user_hash_time FROM ".PX."users WHERE ID = '" . $id . "'") : time();
				
				// the link is good for one hour
				if ($rs && hash_equals($this->reset_token_hash($key), (string) $rs['user_hash']) && ((time() - (int) $time) < 3600))
				{
					// make new password, update database, send to user, notify
					$new_password = $this->createRandomPassword();
					$password['password'] = $this->password_for_storage($new_password);
					$password['user_hash'] = '';
			
					// update
					$OBJ->db->updateArray(PX.'users', $password, "ID = '$rs[ID]'");
					
					// send email info
					#produce message in txt format 
					$body = "Hi again! Did you miss us already?<br /><br />";
					$body .= "Enclosed are your login details - you may change these after you login (Preferences).<br /><br />";
					$body .= "Login: [your_email_address]<br />";
					$body .= "Password: $new_password<br /><br />";
					$body .= "URL: " . $this->mail_baseurl() . "/ndxzstudio/ <br /><br />";
					$body .= "Indexhibit probably loves you. ;)";

					// load mail class
					$mail =& load_class('mail', true, 'lib');
					
					$mail->setTo($rs['email'], 'From your website');
					$mail->setSubject('Indexhibit Password Reset');
					$mail->setMessage($body);
					$mail->addMailHeader('Reply-To', 'noreply@indexhibit.org', 'indexhibit.org');
					$mail->addGenericHeader('X-Mailer', 'PHP/' . phpversion());
					$mail->addGenericHeader('Content-Type', 'text/html; charset="utf-8"');
					$mail->setWrap(100);
						
					$mail->send();
					
					show_login('almost there, check your email', true, true);
				}
				else
				{
					show_login('something is wrong');
				}
			}
			else
			{
				show_login('something is wrong');
			}
		}
		
		// retreieving
		if (isset($_POST['retrievePassword'])) 
		{
			$email = getPOST('email', null, 'connect', 100);
			$clean['email'] = md5($email);
			
			// not more than a few requests, and always the same answer: it does not tell
			// which addresses belong to a user
			$keys = $this->attempt_keys('reset', strtolower(trim((string) $email)));
			
			if ($this->too_many_attempts($keys))
			{
				show_login('check your email for information', false);
			}
			
			$this->add_attempt($keys);
			
			// search for info
			$rs = $OBJ->db->fetchRecord("SELECT ID, email, userid, user_name, user_surname, password 
				FROM ".PX."users 
				WHERE MD5(email) = '$clean[email]' 
				AND user_active = '1'");
			
			if ($rs)
			{
				// invalidate any existing login session and store a reset token
				$reset = ndxz_login_token_new();
				$update = array('user_hash' => $this->reset_token_hash($reset));
				if ($this->session_time_column) $update['user_hash_time'] = time();
				$OBJ->db->updateArray(PX.'users', $update, "ID = '" . $rs['ID'] . "'");
				
				#produce message in txt format 
				$body = "Hello from your Indexhibit website!<br /><br />";
				$body .= "Somebody requested a new password - was that you?<br /><br />";
				$body .= "If this is a mistake do nothing - your password has not been reset yet.<br /><br />";
				$body .= "Otherwise, follow the link below to continue reset:<br /><br />";
				$body .= "URL: " . $this->mail_baseurl() . "/ndxzstudio/?id=" . $rs['ID'] . "&key=" . $reset . "<br /><br />";
				$body .= "Byeeeeeeee... ;)";
				
				// reset these
				setcookie('ndxz_accessed', '', ndxz_auth_cookie_options(time() - 3600));
				
				// load mail class
				$mail =& load_class('mail', true, 'lib');
				
				$mail->setTo($rs['email'], 'From your website');
				$mail->setSubject('Indexhibit Password Reset');
				$mail->setMessage($body);
				$mail->addMailHeader('Reply-To', 'noreply@indexhibit.org', 'indexhibit.org');
				$mail->addGenericHeader('X-Mailer', 'PHP/' . phpversion());
				$mail->addGenericHeader('Content-Type', 'text/html; charset="utf-8"');
				$mail->setWrap(100);
					
				$mail->send();
								
				show_login('check your email for information', false);
			}
			else
			{
				// the same answer as for an address that is known
				show_login('check your email for information', false);
			}
		}
		
		// if logging in
		if (isset($_POST['submitLogin'])) 
		{	
			$login = getPOST('uid', null, 'connect', 100);
			$password = getPOST('pwd', null, 'connect', 100);
			
			// a limit that the visitor can not remove: kept in the database, by address and by account
			$keys = $this->attempt_keys('login', (string) $login);
			
			if ($this->too_many_attempts($keys))
			{
				$this->prefs = false;
				show_login('login err');
			}
			
			$this->prefs = $OBJ->db->fetchRecord("SELECT * FROM ".PX."users 
				WHERE (MD5(userid) = '" . md5($login) . "' OR MD5(email) = '" . md5($login) . "') 
				AND user_active = '1'");
				
			if ($this->prefs && ndxz_password_verify($password, $this->prefs['password']))
			{
				$this->clear_attempts($keys[1]);
				$this->ensure_security_schema();
				// migrate legacy md5 passwords to password_hash()
				if (ndxz_password_needs_rehash($this->prefs['password']) && $this->db_ensure_password_column_length())
				{
					$OBJ->db->updateArray(PX.'users', array('password' => ndxz_password_hash($password)), "ID='" . $this->prefs['ID'] . "'");
				}
				
				// create a new random login token upon login
				$token = ndxz_login_token_new();
				$temp['user_hash'] = ndxz_login_token_hash($token);
				if ($this->session_time_column) $temp['user_hash_time'] = time();

				$OBJ->db->updateArray(PX.'users', $temp, "ID='".$this->prefs['ID']."'");
				$this->prefs['user_hash'] = $temp['user_hash'];
				
				setcookie('ndxz_hash', $temp['user_hash'], ndxz_auth_cookie_options(time()+3600*24*2));
				setcookie('ndxz_access', $token, ndxz_auth_cookie_options(time()+3600*24*2));
				
				// if it was set
				if (isset($_COOKIE['ndxz_accessed']))
				{
					setcookie('ndxz_accessed', '', ndxz_auth_cookie_options(time() - 3600));
				}

				$this->settings();
				return;
			}
			else
			{
				$this->add_attempt($keys);
				
				// let's track failed login attempts
				$attempt = (isset($_COOKIE['ndxz_accessed'])) ? (((int) $_COOKIE['ndxz_accessed']) + 1) : 1;
				
				setcookie('ndxz_accessed', $attempt, ndxz_auth_cookie_options(time()+3600));
				
				show_login('login err');
			}
		}

		// return access
		if (isset($_COOKIE['ndxz_access']) && isset($_COOKIE['ndxz_hash'])) 
		{
			$token = (string) $_COOKIE['ndxz_access'];
			$hash = (string) $_COOKIE['ndxz_hash'];
			
			if (preg_match('/^[a-f0-9]{64}$/', $token) && preg_match('/^[a-f0-9]{32}$/', $hash))
			{
				$token_hash = ndxz_login_token_hash($token);
				
				$this->prefs = $OBJ->db->fetchRecord("SELECT * FROM ".PX."users 
					WHERE user_hash = '" . $token_hash . "' 
					AND user_active = '1'");
					
				// a session ends after two days without a request
				if ($this->prefs && array_key_exists('user_hash_time', $this->prefs) && ((int) $this->prefs['user_hash_time'] > 0)
					&& ((time() - (int) $this->prefs['user_hash_time']) > 3600*24*2))
				{
					$this->prefs = false;
				}
				
				if ($this->prefs && hash_equals($token_hash, (string) $this->prefs['user_hash']) && hash_equals($hash, $token_hash))
				{	
					// once an hour (not at every request) the time of the session is renewed
					if (array_key_exists('user_hash_time', $this->prefs) && ((time() - (int) $this->prefs['user_hash_time']) > 3600))
					{
						$OBJ->db->query("UPDATE ".PX."users SET user_hash_time = " . time() . " WHERE ID = '" . (int) $this->prefs['ID'] . "'");
					}
					
					// we'll update each time so no more weird logouts
					setcookie('ndxz_hash', $token_hash, ndxz_auth_cookie_options(time()+3600*24*2));
					setcookie('ndxz_access', $token, ndxz_auth_cookie_options(time()+3600*24*2));
					
					$this->settings();
					return;
				}
			}
		}

		show_login();
	}
	
	// ------------------------------------------------------------------
	// sessions that end, and a limit on the attempts (kept in the database:
	// a cookie that the attacker does not send limits nothing)
	// ------------------------------------------------------------------
	
	public $schema_ok;
	public $session_time_column;
	
	/**
	* The table of the attempts and the column with the time of the session. Both are made
	* when they are missing (an installation of an earlier version has neither).
	*
	* @param void
	* @return boolean
	*/
	public function ensure_security_schema()
	{
		$OBJ =& get_instance();
		
		if (isset($this->schema_ok)) return $this->schema_ok;
		
		$this->schema_ok = ndxz_attempts_ready();
		
		$rs = $OBJ->db->fetchRecord("SHOW COLUMNS FROM ".PX."users LIKE 'user_hash_time'");
		
		if (!$rs) $OBJ->db->query("ALTER TABLE ".PX."users ADD user_hash_time int(11) NOT NULL DEFAULT '0'");
		
		$rs = $OBJ->db->fetchRecord("SHOW COLUMNS FROM ".PX."users LIKE 'user_hash_time'");
		$this->session_time_column = ($rs) ? true : false;
		
		return $this->schema_ok;
	}
	
	public function attempt_keys($prefix, $name='') { return ndxz_attempt_keys($prefix, $name); }
	
	public function too_many_attempts($keys)
	{
		$this->ensure_security_schema();
		return ndxz_attempts_exceeded($keys, array(20, 8));
	}
	
	public function add_attempt($keys) { ndxz_attempts_add($keys); }
	
	public function clear_attempts($key) { ndxz_attempts_clear($key); }

	/**
	* Make sure the password column is long enough for password_hash().
	* Older installs use varchar(32) (md5). The upgrade to 2.2.0 widens it,
	* this is a fallback in case the upgrade was not run yet.
	*
	* @param void
	* @return boolean
	*/
	public function db_ensure_password_column_length()
	{
		$OBJ =& get_instance();
		
		if (isset($this->password_column_ok)) return $this->password_column_ok;
		
		if ($this->password_column_length() < 255)
		{
			$OBJ->db->query("ALTER TABLE ".PX."users MODIFY password varchar(255) NOT NULL DEFAULT ''");
		}
		
		$this->password_column_ok = ($this->password_column_length() >= 255);
		return $this->password_column_ok;
	}
	
	
	public function password_column_length()
	{
		$OBJ =& get_instance();
		
		$rs = $OBJ->db->fetchRecord("SHOW COLUMNS FROM ".PX."users LIKE 'password'");
		
		return ($rs && preg_match('/\((\d+)\)/', $rs['Type'], $m)) ? (int) $m[1] : 0;
	}
	
	
	/**
	* Returns the password in the form it should be stored.
	* Falls back to legacy md5 only if the column can't hold a real hash.
	*
	* @param string $password
	* @return string
	*/
	public function password_for_storage($password)
	{
		return ($this->db_ensure_password_column_length()) ? 
			ndxz_password_hash($password) : md5((string) $password);
	}
	
	/**
	* Returns user preferences array or error
	*
	* @param void
	* @return mixed
	*/
	public function remoteLogin()
	{
		$OBJ =& get_instance();
		
		$p =& load_class('processor', TRUE, 'lib');
	
		$hash = $p->process('hash', array('alpha'));
		$token = $p->process('access', array('alpha'));
		
		if ($hash == '' || $token == '') return;
		
		$token_hash = ndxz_login_token_hash($token);

		$this->prefs = $OBJ->db->fetchRecord("SELECT * FROM ".PX."users 
			WHERE user_hash = '" . $token_hash . "' 
			AND user_active = '1'");
				
		if ($this->prefs && hash_equals($token_hash, (string) $this->prefs['user_hash']))
		{	
			$this->settings();
		}
	}


	// The address of the site in a mail: the one that was written to the configuration when the site
	// was installed (SITE_URL), not what the request says (a visitor can send any host name)
	public function mail_baseurl()
	{
		return (defined('SITE_URL') && SITE_URL != '') ? rtrim(SITE_URL, '/') : BASEURL;
	}


	// the token of a link for a new password (it can not be used as a login token)
	public function reset_token_hash($token)
	{
		return 'r' . substr(md5('reset|' . (string) $token), 0, 31);
	}


	public function is_admin()
	{
		return ($this->prefs['user_admin'] == 1) ? true : false;
	}
	
	
	public function createRandomPassword($limit=12)
	{
		$chars = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ023456789';
		$max = strlen($chars) - 1;
		$pass = '';

		for ($i = 0; $i < $limit; $i++)
		{
			$pass .= $chars[random_int(0, $max)];
		}

		return $pass;
	}
}
