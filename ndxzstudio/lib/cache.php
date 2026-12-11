<?php if (!defined('SITE')) exit('No direct script access allowed');

#[AllowDynamicProperties]
class Cache
{
	public $uri;
	public $mod;
	public $cached = FALSE;
	public $modular;
	public $include_file;
	public $file_path;
	public $file_name;
	public $expires;
	public $expired;
	public $extension;
	public $output;
	public $allowed = false;
	public $defaults = array();
	public $ext;
	
	public function __construct()
	{
		global $default;

		$this->defaults = $default;
	}
	
	public function cache_age()
	{
		return adjust_now(-$this->defaults['cache_time']);
	}

	public function show_cached()
	{
		// the page is sent as it is: a cached file is never run as PHP
		if (is_file($this->uri)) readfile($this->uri);
	}

	// a password (of the site, of a section or of a page) is in use: then a page of the
	// cache could be shown to somebody who has not entered it
	public function protection_in_use()
	{
		$OBJ =& get_instance();
		
		if (isset($this->in_use)) return $this->in_use;
		
		$this->in_use = false;
		
		// the password of the whole site
		if ($OBJ->hook->registered_hook('site_protect') && !empty($OBJ->hook->options['site_password']['password']))
		{
			$this->in_use = true;
			return true;
		}
		
		$rs = $OBJ->db->fetchRecord("SELECT id FROM ".PX."objects WHERE pwd != '' LIMIT 1");
		if ($rs) $this->in_use = true;
		
		if (!$this->in_use)
		{
			$rs = $OBJ->db->fetchRecord("SELECT secid FROM ".PX."sections WHERE sec_pwd != '' LIMIT 1");
			if ($rs) $this->in_use = true;
		}
		
		return $this->in_use;
	}
	
	public $in_use;

	public function check_cached($uri='')
	{
		// REVIEW LATER
		// check for inputs - no caching if they exist
		// (the cache is by the path only: a request with a query or a post is never from it)
		if ((!empty($_GET)) || (!empty($_POST)))
		{
			$this->defaults['caching'] = false;
			$this->cached = false;
			return;
		}

		///if ($this->defaults['caching'] != true) return false;
		
		// what about mobile - prefix file name
		$prefix = $this->if_mobile();

		$this->uri = DIRNAME . '/ndxzsite/cache/' . md5($prefix . $uri) . '.html';
		
		// if cached 'true'
		if ($this->page_cached($this->uri) == true)
		{
			$this->cached = ($this->cache_age() < date("Y-m-d H:i:s", filemtime($this->uri))) ? true : false;
			
			// not when there are passwords: the site password and the passwords of the
			// pages are checked after this
			if ($this->cached && $this->protection_in_use()) $this->cached = false;
		}
		else
		{
			$this->cached = false;
		}
	}
	
	public function page_cached()
	{
		return (file_exists($this->uri)) ? true : false;
	}
	
	public function if_mobile()
	{
		$OBJ =& get_instance();
		
		$prefix = ($OBJ->vars->default['isMobile'] == true) ? 'mobile' : '';
		
		return $prefix;
	}

	public function makeCache($url, $content, $allowed=true)
	{
		$OBJ =& get_instance();

		// if there is no content don't do it
		if ($content == '') return;
		if ($allowed == false) return;
		if ((!empty($_GET)) || (!empty($_POST))) return;
		
		// a page that was made for somebody who entered a password is not for everybody
		if ($this->protection_in_use()) return;
		
		// what about mobile - prefix file name
		$prefix = $this->if_mobile();
		
		// do not cache is page is protected
		if ($OBJ->page->protected == false)
		{
			$filename = md5($prefix . $url) . '.html';

			if (!$handle = fopen(DIRNAME . '/ndxzsite/cache/' . $filename, 'w+')) 
			{
				// error note
			}
		
			// add an expiration date/time to file
			if (is_dir(DIRNAME . '/ndxzsite/cache/') && is_writable(DIRNAME . '/ndxzsite/cache/')) 
			{
				if (fwrite($handle, $content) === FALSE) 
				{  
					// error note
				}
			
				fclose($handle);
			}
		
			clearstatcache();
		}
		
		return;
	}
	
	
	public function delete_cached($url)
	{
		foreach (array('', 'mobile') as $prefix)
		{
			if (file_exists(DIRNAME . '/ndxzsite/cache/' . md5($prefix . $url) . '.html'))
				@unlink(DIRNAME . '/ndxzsite/cache/' . md5($prefix . $url) . '.html');
		}

		return;
	}
	
	
	public function delete_all_cache()
	{
		if (!$dirhandle = @opendir(DIRNAME . '/ndxzsite/cache/')) return;

		while (false !== ($filename = readdir($dirhandle))) 
		{
			if ($filename != "." && $filename != "..") 
			{
				$filename = DIRNAME . '/ndxzsite/cache/' . $filename;
				@unlink($filename);
			}
		}
	}
	
	
	public function delete_all_dimgs()
	{
		if (!$dirhandle = @opendir(DIRNAME . '/files/dimgs/')) return;

		while (false !== ($filename = readdir($dirhandle))) 
		{
			if ($filename != "." && $filename != "..") 
			{
				$filename = DIRNAME . '/files/dimgs/' . $filename;
				@unlink($filename);
			}
		}
	}
}