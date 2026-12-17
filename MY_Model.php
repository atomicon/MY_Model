<?php

/**
 * MY_Model
 *
 * A class to wrap database functions
 *
 * @author Yvo van Dillen
 * @version 1.0.0
 * @access public
 */
class MY_Model
{
	// core variables
	public $table;
	public $primary_key;

	// row variables
	public $row;

	// for compatibility with php 8.x+
	public $var;

	// all rows as objects
	public $all;

	// store queries
	public $queries;

	// database metadata
	static $_table_data = [];
	static $_table_data_cache_path = null;
	static $_table_data_cache_ttl = 900;

	/**
	 *  @brief Construct the object and set it up
	 *
	 *  @return void
	 *
	 */
	public function __construct($id = null)
	{
		// setup cache
		self::$_table_data_cache_path =
			APPPATH . "cache" . DIRECTORY_SEPARATOR . "_table_data_cache.php";
		// get table data
		$this->table_data();
		// get table name of this object
		if (empty($this->table)) {
			// try to get the classname if the tableis empty
			$this->table = get_class($this);
			// remove _model
			$this->table = str_replace("_model", "", $object_name);
			// transform to lowercase
			$this->table = strtolower($object_name);
			// add an 's'
			$this->table .= "s";
		}
		// fetch primary key
		$this->primary_key = $this->primary_key();
		// reset object
		$this->reset();
		// if given an $id
		if (!empty($id)) {
			$this->get($id);
		}
	}

	/**
	 *  @brief Reset variables in this object
	 *
	 *  @return $this
	 *
	 */
	public function reset()
	{
		// reset the var/row/queries and reset the all variable
		$this->var = $this->row = $this->queries = [];
		$this->all = [&$this];
		return $this;
	}

	/**
	 *  @brief Get object(s) from database
	 *
	 *  @return $this
	 *
	 *  @details Accepts one parameter (assuming primary_key)
	 *
	 */
	public function get()
	{
		// empty variables
		$this->reset();
		// do we have an argument? assume it's the primary key
		if (func_num_args() > 0) {
			$id = func_get_arg(0);
			$this->db->where($this->primary_key, $id);
		}
		// execute and store the query result
		$this->query_result = $this->db->get($this->table);
		$result = $this->query_result->result_array();
		// log query
		$this->queries[] = $this->db->last_query();

		// fill the all table with the first as a reference to self
		$count = 0;
		$model = &$this;
		$this->all = [&$this];

		// loop over the result array
		foreach ($result as $row) {
			// if the loop count > 0
			if ($count > 0) {
				// create a new model to add
				$class = get_class($this);
				$model = new $class();
			}
			// loop over the row variables (in case of joins)
			foreach ($row as $name => $value) {
				$model->$name = $value;
			}
			// if the loop count > 0 add it to the all
			if ($count > 0) {
				$this->all[] = $model;
			}
			$count++;
		}
		return $this;
	}

	/**
	 *  @brief Save object to database
	 *
	 *  @return boolean
	 *
	 */
	public function save()
	{
		// get row data
		$data = $this->row;
		// empty primary key? insert. else update.
		if (empty($this->primary_key) ||
			empty($this->row[$this->primary_key])) {
			// execute
			if ($this->db->insert($this->table, $data)) {
				// log query
				$this->queries[] = $this->db->last_query();
				// set primary key with last insert id
				$this->row[$this->primary_key] = $this->db->insert_id();
				// success
				return true;
			}
		} else {
			// unset the primary key
			unset($data[$this->primary_key]);
			// setup the query
			$this->db->where(
				$this->primary_key,
				$this->row[$this->primary_key],
			);
			$this->db->set($data);
			// execute
			if ($this->db->update($this->table)) {
				// log query
				$this->queries[] = $this->db->last_query();
				// success
				return true;
			}
		}
		// error
		return false;
	}

	// Magic functions ---------------------------------------------------

	/**
	 *  @brief Check if property exists
	 *
	 *  @param string $key Name of the property
	 *  @return mixed if found
	 *
	 *  @details Searches in order: $this->row, $this->$key, $this->var, codeigniter->$key
	 *
	 */
	public function __isset($key)
	{
		// search row data
		if (is_array($this->row) && array_key_exists($key, $this->row)) {
			return true;
		}
		// search properties of this class
		if (property_exists($this, $key)) {
			return true;
		}
		// search dynamic data
		if (is_array($this->var) && array_key_exists($key, $this->var)) {
			return true;
		}
		// search properties of ci instance
		$ci = &get_instance();
		if (property_exists($ci, $key)) {
			return true;
		}
		// search magic method
		$method = '__get_' . $key;
		if (method_exists($this, $method)) {
			return true;
		}
		return false;
	}

	/**
	 *  @brief Get property of the object
	 *
	 *  @param string $key Name of the property
	 *  @return mixed if found
	 *
	 *  @details Searches in order: $this->row, $this->$key, $this->var, codeigniter->$key
	 *
	 */
	public function __get($key)
	{
		// search row data
		if (is_array($this->row) && array_key_exists($key, $this->row)) {
			return $this->row[$key];
		}
		// search properties of this class
		if (property_exists($this, $key)) {
			return $this->$key;
		}
		// search dynamic data
		if (is_array($this->var) && array_key_exists($key, $this->var)) {
			return $this->var[$key];
		}
		// search properties of ci instance
		$ci = &get_instance();
		if (property_exists($ci, $key)) {
			return $ci->$key;
		}
		// search magic method
		$method = '__get_' . $key;
		if (method_exists($this, $method)) {
			return call_user_func([$this, $method]);
		}
		return null;
	}

	/**
	 *  @brief Set property of the object
	 *
	 *  @param string $key Name of the property
	 *  @param mixed $value Value of the property
	 *  @return $this
	 *
	 *  @details Sets in order: $this->row, $this->$key, codeigniter->$key, $this->var
	 *
	 */
	public function __set($key, $value)
	{
		// set row data
		if (!empty(self::$_table_data[$this->table][$key])) {
			$this->row[$key] = $value;
			return;
		}
		// set properties of this class
		if (property_exists($this, $key)) {
			$this->$key = $value;
			return;
		}
		// set properties of ci instance
		$ci = &get_instance();
		if (property_exists($ci, $key)) {
			$ci->$key = $value;
			return;
		}
		// set dynamic data
		$this->var[$key] = $value;
		return $this;
	}

	/**
	 *  @brief Calls a method on this object
	 *
	 *  @param string $method Method to call
	 *  @param array $args Array of arguments
	 *  @return $this->$method($args)
	 *
	 *  @details Calls in order: $this->$method, $this->db->$method, codeigniter->$method
	 *
	 */
	public function __call($method, $args)
	{
		// this object
		if (method_exists($this, $method)) {
			return call_user_func_array([$this, $method], $args);
		}
		// database object
		if (method_exists($this->db, $method)) {
			return call_user_func_array([$this->db, $method], $args);
		}
		// instance
		$ci = &get_instance();
		if (method_exists($ci, $method)) {
			return call_user_func_array([$ci, $method], $args);
		}
		return null;
	}

	// Table information ---------------------------------------------------

	/**
	 *  @brief Retieve table data of the database
	 *
	 *  @param [in] $force_reload Boolean whether to force reload the info
	 *  @return array The table data
	 *
	 *  @details
	 */
	static function table_data($force_reload = false)
	{
		// reload the table data?
		if ($force_reload) {
			self::$_table_data = [];
		} else {
			// already loaded?
			if (!empty(self::$_table_data)) {
				return self::$_table_data;
			}
		}

		// is the cache ttl set and does the cache file exists?
		if (!$force_reload &&
			(int) self::$_table_data_cache_ttl > 0 &&
			file_exists(self::$_table_data_cache_path)) {
			// calculate the expiry based on modified date
			$expires =
				filemtime(self::$_table_data_cache_path) +
				(int) self::$_table_data_cache_ttl;
			// is the cache not expired?
			if (time() < $expires) {
				// load the cache file
				include self::$_table_data_cache_path;
				// is the cache data set?
				if (!empty($_table_data_cache)) {
					// set the cache data
					self::$_table_data = $_table_data_cache;
					// free up memory
					$_table_data_cache = null;
					// return the cache data
					return self::$_table_data;
				}
			}
		}

		// contruct table data
		$ci = &get_instance();
		foreach ($ci->db->list_tables() as $table) {
			self::$_table_data[$table] = [];
			foreach ($ci->db->field_data($table) as $field) {
				$name = $field->name;
				self::$_table_data[$table][$name] = (array) $field;
			}
		}

		// is the cache ttl set
		if ((int) self::$_table_data_cache_ttl > 0) {
			// construct the cache content
			$php = sprintf("<?php\n\n// Created: %s\n// Expires: %s\n\$_table_data_cache = %s;",
				date("Y-m-d H:i:s"),
				date("Y-m-d H:i:s", time() + self::$_table_data_cache_ttl),
				var_export(self::$_table_data, true),
			);
			// try to write the cache data
			@file_put_contents(self::$_table_data_cache_path, $php);
		}
		return self::$_table_data;
	}

	/**
	 *  @brief Get the primary key of this object
	 *
	 *  @return mixed The primary key if found
	 *
	 */
	public function primary_key()
	{
		if (empty($this->primary_key)) {
			if (!empty(self::$_table_data[$this->table]) &&
				is_array(self::$_table_data[$this->table])) {
				// find the primary key
				foreach (self::$_table_data[$this->table] as $field) {
					if (!empty($field["name"]) &&
						!empty($field["primary_key"])) {
						if ($field["primary_key"]) {
							$this->primary_key = $field["name"];
							break;
						}
					}
				}
			}
		}
		return $this->primary_key;
	}
}
