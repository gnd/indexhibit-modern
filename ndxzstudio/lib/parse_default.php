<?php if (!defined('SITE')) exit('No direct script access allowed');

/**
* Parse class
*
* Used to parse frontend template for output
* 
* @version 1.0
* @author Vaska 
*/
#[AllowDynamicProperties]
class Parse_default
{
	public $plugins;
	public $cache_enabled;
	public $code;
	public $vars;
	
	// 'editor' variables
	public $html;
	public $css;
	public $content;
	public $content_id;
	public $process;
	public $advanced = false;
	public $canvas = 0;

	/**
	* Returns string
	*
	* @param void
	* @return string
	*/
	public function parsing()
	{
		$OBJ =& get_instance();
		global $default;

		// legacy regex for variables
		$output = str_replace(array("<%", "%>"), array('{{', '}}'), $this->code);

		$output = $this->parser($output);
		
		// after the first parse we should unset our $_POST variables
		// we don't want posts posting twice every time...
		if (isset($_POST)) unset($_POST);
		
		//$output = $this->legacy_parser($output);

		$output = $this->parser($this->doVariables($output));
		
		// media parser
		$output = $this->media_parser($this->doVariables($output));
		
		// allows us to compile js and css as we move forward
		$output = $this->last_parse($this->doVariables($output));
		
		// Never eval() user or database supplied content. Raw PHP in
		// templates/content is stripped to prevent arbitrary code execution.
		$output = preg_replace('|<\?[php]?(.)*\?>|sUi', '', $output);
			
		// make a hook for post parsing
		return $output;
	}
	
	
	/// ????
	// only for content in the front_exhibit
	public function pre_parse($input='')
	{
		$OBJ =& get_instance();
		global $default;
		
		if ($input == '') return;

		// twice so we can have plugins and vars in our content var
		$output = $this->parser($this->doVariables($input));
		
		// Never eval() user or database supplied content.
		return preg_replace('|<\?[php]?(.)*\?>|sUi', '', $output);
	}
	
	
	/**
	* Returns callback'd string
	* Called at end of parsing cycle
	*
	* @param string $text
	* @return string
	*/
	public function last_parse($text)
	{
		// called up last so we can concantenate our js and css rules
		//$f = "/<last:(\S+)\b(.*)(?:(?<!br )(\/))?" . chr(62) . "(?(3)|(.+)<\/last:\1>)/sUi";
		$f = "/<last:(?P<function>\S+)\s+(?P<variables>.*)\/>/sUi";
		return preg_replace_callback($f, array($this, 'processTags'), $text);
	}


	/**
	* Returns callback'd string
	*
	* @param string $text
	* @return string
	*/
	public function parser($text)
	{
		$f = "/<plugin:(?P<function>\S+)\s+(?P<variables>.*)\/>/sUi";
		return preg_replace_callback($f, array($this, 'processTags'), $text);
	}
	
	
	public function legacy_parser($text)
	{
		$f = "/<plug:(\S+)\b(.*)(?:(?<!br )(\/))?" . chr(62) . "(?(3)|(.+)<\/plug:\1>)/sUi";
		return preg_replace_callback($f, array($this, 'processTags'), $text);
	}
	
	
	/**
	* Returns callback'd string
	*
	* @param string $text
	* @return string
	*/
	public function media_parser($text)
	{
		$f = "/<media:(?P<function>\S+)\s+(?P<variables>.*)\/>/sUi";
		return preg_replace_callback($f, array($this, 'processTags'), $text);
	}


	/**
	* Returns callback'd system variables
	*
	* @param string $text
	* @return string
	*/
	public function doVariables($text)
	{
		$f = "|{{(.*)}}|Ui";
		
		return preg_replace_callback($f, array($this, 'getVar'), $text);
	}


	/**
	* Returns system variables
	*
	* @param string $name
	* @return string
	*/
	public function getVar($name)
	{
		$OBJ =& get_instance();

		$theVar = trim($name[1]);

		// excluded
		if ($theVar == 'password') return null;
		
		// need to put it back just like we found it if not found
		if (isset($OBJ->vars->exhibit[$theVar]))
		{
			if ($OBJ->vars->exhibit[$theVar] == '')
			{
				return null;
			}
			else
			{
				return $OBJ->vars->exhibit[$theVar];
			}
		}
		else
		{
			return '{{' . $theVar . '}}'; 
		}
	}


	/**
	* Returns adjusted array for tags
	* (we aren't using this right now)
	*
	* @param string $input
	* @return string
	*/
	public function converTags($input)
	{
		if ($input == '') return NULL;
		$tags_array = implode('|', explode(',', $input));
		return $tags_array;
	}


	/**
	* Returns callback for function
	*
	* @param array $match
	* @return string
	*/
	public function processTags($match)
	{
		$OBJ =& get_instance();
		
		$arg_list = func_get_args();

		$tmp_func = explode(':', $arg_list[0]['function']);
		$this->func = preg_replace('/[^a-z0-9_-]/i', '', trim($tmp_func[0]));
		$this->method = (isset($tmp_func[1])) ? preg_replace('/[^a-z0-9_-]/i', '', $tmp_func[1]) : '';
		$this->variables = (isset($arg_list[0]['variables'])) ? $arg_list[0]['variables'] : '';
		
		// make the variables
		$args = explode(',', $this->variables);
		$args = array_map('trim', $args);
		$args = $this->getArgs($args);

		// A tag can only call a plugin: a class or a function that a plugin file defines
		// (or the page class of the program, with the methods that templates use).
		// The text of a page can hold tags, so a tag must never reach any other
		// function or class of PHP.
		$plugin_file = false;
		
		// we check first in the user plugin folder to see if there is an override
		// template specific option
		$theme = preg_replace('/[^a-z0-9_-]/i', '', (string) $OBJ->vars->exhibit['obj_theme']);
		
		if (($this->func != '') && ($theme != '') && file_exists(DIRNAME . '/ndxzsite/' . $theme . '/plugin.' . $this->func . '.php'))
		{
			$plugin_file = DIRNAME . '/ndxzsite/' . $theme . '/plugin.' . $this->func . '.php';
		}
		elseif (($this->func != '') && file_exists(DIRNAME . '/ndxzsite/plugin/plugin.' . $this->func . '.php'))
		{
			$plugin_file = DIRNAME . '/ndxzsite/plugin/plugin.' . $this->func . '.php';
		}
		
		if ($plugin_file !== false) include_once $plugin_file;
		
		$method = trim($this->method);

		if ($this->func == 'page')
		{
			// the page class of the program: only what a template calls
			if (($method == '') || (strncmp($method, '_', 1) == 0) || in_array(strtolower($method), $this->page_blocked, true)) return;
			
			if (class_exists('page'))
			{
				$OBJ->dyn_class('page');
			}
			
			if (class_exists('page') && isset($OBJ->page) && method_exists($OBJ->page, $method))
			{
				return call_user_func_array(array($OBJ->page, $method), $args);
			}
			
			return;
		}
		
		// not a plugin: nothing to call
		if ($plugin_file === false) return;
		
		if (class_exists($this->func)) 
		{
			$tmp = $this->func;
			
			// the class has to come from the plugin file
			if ((new ReflectionClass($tmp))->getFileName() !== realpath($plugin_file)) return;
			
			$OBJ->dyn_class($this->func);
			
			// only if it exists, and not a magic method
			if (($method != '') && (strncmp($method, '__', 2) != 0) && method_exists($OBJ->$tmp, $method))
			{
				return call_user_func_array(array($OBJ->$tmp, $method), $args);
			}
		}	
		elseif (function_exists($this->func))
		{
			// the function has to come from the plugin file
			if ((new ReflectionFunction($this->func))->getFileName() !== realpath($plugin_file)) return;
			
			return call_user_func_array($this->func, $args);
		}
		
		return;
	}

	// methods of the page class that are not for the tags of a template or of a page
	public $page_blocked = array('init_page', 'sysvar', 'changevar', 'makevar', 'load_plugin', 'getargs',
		'add_jquery', 'add_prototype', 'add_jquery_onready', 'add_prototype_onready', 'add_lib_js',
		'remove_lib_js', 'delay_load_last', 'get_imgs');

	/**
	* Returns parameters for function
	*
	* @param array $args
	* @return string
	*/
	public function getArgs($args)
	{
		if ($args == NULL) return;

		foreach ($args as $arg)
		{
			// var
			$arg = preg_replace('/^.*=/', '', $arg);
			// front
			$arg = preg_replace('/^(\'|")/', '', $arg);
			// back
			$var[] = preg_replace('/(\'|")$/', '', $arg);
		}

		return $var;
	}
}