<?php
	class QErrorLogViewer extends QBaseClass {
		/**
		 * Bumped whenever the structure of the cache (log.json) changes, so that an old cache is rebuilt
		 */
		const CacheVersion = 2;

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
		 * @deprecated the cache is now log.json (see GetLogCachePath()); log.xml is removed when the cache is rebuilt
		 * @return string
		 */
		public function GetLogXmlPath() {
			return $this->strErrorLogPath . '/log.xml';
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
		 * Each item is the metadata of one logged error (see QErrorHandler::GetMetadata()), with at least
		 * valid, filename, isoDateTime, type, title, script, server and agent.  An item whose file has no
		 * readable metadata has valid = false, and only filename and isoDateTime (from the filename).
		 * Error logs written before the metadata became JSON (with the old XML metadata) are read too.
		 * @return stdClass[]
		 */
		public function GetAsDataSource() {
			return $this->objErrorArray;
		}

		/**
		 * Reads the metadata of one logged error file: the JSON metadata, or else the old XML metadata
		 * @param string $strFilePath absolute path to the logged error file
		 * @return stdClass the metadata, with valid = false if none could be read
		 */
		public static function ParseErrorFile($strFilePath) {
			$strFile = basename($strFilePath);
			$strFileContent = @file_get_contents($strFilePath);

			if ($strFileContent !== false) {
				// JSON metadata (the last occurrence, in case the rendered page itself contained a marker)
				$intPos = strrpos($strFileContent, QErrorHandler::MetadataMarker);
				if ($intPos !== false) {
					$intStart = $intPos + strlen(QErrorHandler::MetadataMarker);
					$intEnd = strpos($strFileContent, QErrorHandler::MetadataEndMarker, $intStart);
					if ($intEnd !== false) {
						$objMetadata = json_decode(substr($strFileContent, $intStart, $intEnd - $intStart));
						if ($objMetadata instanceof stdClass) {
							$objMetadata->filename = $strFile;
							return $objMetadata;
						}
					}
				}

				// Old XML metadata
				$objMetadata = QErrorLogViewer::ParseLegacyXmlMetadata($strFileContent);
				if ($objMetadata) {
					$objMetadata->filename = $strFile;
					return $objMetadata;
				}
			}

			// No readable metadata: all we know is the filename, and the date/time it encodes
			$objMetadata = new stdClass();
			$objMetadata->valid = false;
			$objMetadata->filename = $strFile;
			$objMetadata->isoDateTime = substr($strFile, 12, 10) . ' ' . substr($strFile, 23, 2) . ':' . substr($strFile, 25, 2) . ':' . substr($strFile, 27, 2);
			return $objMetadata;
		}

		/**
		 * The metadata of an error logged before it became JSON: an "<!--qcodo--<error>...</error>-->" block.
		 * Its values were written unescaped, so a value with a "<" or "&" makes the XML unreadable.
		 * @param string $strFileContent
		 * @return stdClass|null null if there is no such block, or it cannot be read
		 */
		protected static function ParseLegacyXmlMetadata($strFileContent) {
			$intPos = strpos($strFileContent, '<!--qcodo--');
			if ($intPos === false) return null;

			$strXml = substr($strFileContent, $intPos + strlen('<!--qcodo--'));
			$intPos = strpos($strXml, '</error>');
			if ($intPos === false) return null;
			$strXml = substr($strXml, 0, $intPos + strlen('</error>'));

			$blnPreviousFlag = libxml_use_internal_errors(true);
			$objXml = simplexml_load_string($strXml);
			libxml_clear_errors();
			libxml_use_internal_errors($blnPreviousFlag);
			if (!$objXml) return null;

			$objMetadata = new stdClass();
			$objMetadata->valid = true;
			$objMetadata->version = 0;
			foreach (array('type', 'title', 'datetime', 'isoDateTime', 'filename', 'script', 'server', 'agent') as $strKey) {
				$objMetadata->$strKey = isset($objXml->$strKey) ? (string) $objXml->$strKey : null;
			}
			return $objMetadata;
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
		 * already holds for a file, so that only new files are read
		 * @param stdClass|null $objPreviousCache
		 * @return stdClass[] the metadata of every logged error, in filename order
		 */
		protected function GenerateLogCache($objPreviousCache) {
			$objPreviousByFilename = array();
			if ($objPreviousCache) {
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

			// The cache before it became JSON
			if (is_file($this->GetLogXmlPath())) @unlink($this->GetLogXmlPath());

			return $objErrorArray;
		}
	}
