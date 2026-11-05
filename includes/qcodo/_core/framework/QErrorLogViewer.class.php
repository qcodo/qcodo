<?php
	class QErrorLogViewer extends QBaseClass {
		/**
		 * Bumped whenever the structure of the cache (log.json) or what goes into it changes, so that an old
		 * cache is rebuilt from the files (rather than any of its entries reused)
		 */
		const CacheVersion = 3;

		protected $strFileArray = array();
		protected $strErrorLogPath;
		protected $strHash;
		protected $objErrorArray = array();

		public static function GetFileArray($strErrorLogPath) {
			$strFileArray = array();

			$objDirectory = opendir($strErrorLogPath);
			$strPattern = '/qcodo_error_[0-9\-_]+\.html/';
			while ($strFile = readdir($objDirectory))
				if (preg_match($strPattern, $strFile)) {
					$strFileArray[] = $strFile;
				}

			return $strFileArray;
		}

		/**
		 * @return string the path of the cache of every logged error's metadata
		 */
		public function GetLogCachePath() {
			return $this->strErrorLogPath . '/log.json';
		}

		/**
		 * To view the logged errors in a given path, specify the folder path of the folder containing
		 * the logged errors.  It is assumed that the filenames of the logged errors are in the format
		 * of "qcodo_error_YYYY-MM-DD_hhmmss_X.html", where "X" is the microseconds
		 *
		 * Because this will cache a log.json file in this directory, make sure this folder is writable
		 * by the user of the process running this class.  (If it is not, the metadata is still read,
		 * just not cached.)
		 * @param string $strErrorLogPath absolute path to the folder containing error log files
		 * @return QErrorLogViewer
		 */
		public function __construct($strErrorLogPath) {
			$this->strErrorLogPath = $strErrorLogPath;
			$this->strFileArray = QErrorLogViewer::GetFileArray($strErrorLogPath);
			sort($this->strFileArray);

			$this->strHash = md5(QErrorLogViewer::CacheVersion . serialize($this->strFileArray));

			$objCache = $this->ReadLogCache();
			if ($objCache && ($objCache->hash == $this->strHash)) {
				$this->objErrorArray = $objCache->errors;
			} else {
				$this->objErrorArray = $this->GenerateLogCache($objCache);
			}
		}

		/**
		 * If you wish to view the logged error files in this path, you can do so
		 * in a QDataGrid by using this method as the DataSource for the datagrid.
		 *
		 * Note that pagination is not allowed for this -- you must view all items.
		 *
		 * Each item is the metadata of one logged error (QErrorHandler::GetMetadata(): the error's data
		 * without its "details"), with at least valid, filename, isoDateTime, type, title, script, server and
		 * agent.  An item whose file has no readable data has valid = false, and only filename and isoDateTime
		 * (from the filename).
		 * @return stdClass[]
		 */
		public function GetAsDataSource() {
			return $this->objErrorArray;
		}

		/**
		 * Reads the data of one logged error file: the JSON in its
		 * <script type="application/json" id="qcodo-error-data"> (see QErrorHandler::GetErrorData()).  That
		 * JSON can never contain a "<" (JSON_HEX_TAG), so the first "</script>" after the start is its end.
		 * @param string $strFilePath absolute path to the logged error file
		 * @param boolean $blnIncludeDetails whether to keep the "details" (environment, source listing, rendered
		 *        page and global variables), or only the metadata (what the error log lists)
		 * @return stdClass the data, with valid = false if none could be read
		 */
		public static function ParseErrorFile($strFilePath, $blnIncludeDetails = false) {
			$strFile = basename($strFilePath);
			$strFileContent = @file_get_contents($strFilePath);

			if ($strFileContent !== false) {
				$intPos = strpos($strFileContent, QErrorHandler::DataScriptStart);
				if ($intPos !== false) {
					$intStart = $intPos + strlen(QErrorHandler::DataScriptStart);
					$intEnd = strpos($strFileContent, QErrorHandler::DataScriptEnd, $intStart);
					if ($intEnd !== false) {
						$objData = json_decode(substr($strFileContent, $intStart, $intEnd - $intStart));
						if ($objData instanceof stdClass) {
							if (!$blnIncludeDetails) unset($objData->details);
							$objData->filename = $strFile;
							return $objData;
						}
					}
				}
			}

			// No readable data: all we know is the filename, and the date/time it encodes
			$objData = new stdClass();
			$objData->valid = false;
			$objData->filename = $strFile;
			$objData->isoDateTime = substr($strFile, 12, 10) . ' ' . substr($strFile, 23, 2) . ':' . substr($strFile, 25, 2) . ':' . substr($strFile, 27, 2);
			return $objData;
		}

		/**
		 * @return stdClass|null the cache (log.json), or null if there is none or it cannot be read
		 */
		protected function ReadLogCache() {
			$strPath = $this->GetLogCachePath();
			if (!is_file($strPath)) return null;

			$objCache = json_decode(@file_get_contents($strPath));
			if (!($objCache instanceof stdClass) || !isset($objCache->hash) || !isset($objCache->errors) || !is_array($objCache->errors))
				return null;
			return $objCache;
		}

		/**
		 * Builds (and saves) the cache of every logged error's metadata, reusing whatever the previous cache
		 * (if it is of this CacheVersion) already holds for a file, so that only new files are read
		 * @param stdClass|null $objPreviousCache
		 * @return stdClass[] the metadata of every logged error, in filename order
		 */
		protected function GenerateLogCache($objPreviousCache) {
			$objPreviousByFilename = array();
			if ($objPreviousCache && isset($objPreviousCache->version) && ($objPreviousCache->version == QErrorLogViewer::CacheVersion)) {
				foreach ($objPreviousCache->errors as $objMetadata) {
					if (isset($objMetadata->filename)) $objPreviousByFilename[$objMetadata->filename] = $objMetadata;
				}
			}

			$objErrorArray = array();
			foreach ($this->strFileArray as $strFile) {
				if (array_key_exists($strFile, $objPreviousByFilename))
					$objErrorArray[] = $objPreviousByFilename[$strFile];
				else
					$objErrorArray[] = QErrorLogViewer::ParseErrorFile($this->strErrorLogPath . '/' . $strFile);
			}

			$objCache = new stdClass();
			$objCache->version = QErrorLogViewer::CacheVersion;
			$objCache->hash = $this->strHash;
			$objCache->count = count($objErrorArray);
			$objCache->errors = $objErrorArray;

			@file_put_contents($this->GetLogCachePath(),
				json_encode($objCache, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));

			return $objErrorArray;
		}
	}
