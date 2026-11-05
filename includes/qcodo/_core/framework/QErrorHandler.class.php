<?php
	/**
	 * Qcodo Error Handler
	 *
	 * If we are in this class, we must assume that the application is in an unstable state.
	 *
	 * Thus, we cannot depend on any other qcodo or application-based classes or objects
	 * to help with the error processing.
	 *
	 * Therefore, all classes and functionality for error handling must be defined in this class
	 * in order to minimize any dependency on the rest of the framework.
	 *
	 * A logged error is a self-contained HTML file (assets/error_dump.inc.php): ALL of the error's data is
	 * embedded in it as JSON (see GetErrorData()), in
	 *     <script type="application/json" id="qcodo-error-data">{...}</script>
	 * and the page renders itself from that JSON with its own inline script.  QErrorLogViewer reads the JSON
	 * back out of the file.
	 */
	class QErrorHandler {
		// Static Properties that should always be set on any error
		public static $Type;
		public static $Message;
		public static $ObjectType;
		public static $Filename;
		public static $LineNumber;
		public static $StackTrace;
		/**
		 * The exception's code (getCode()), or null for a PHP error
		 * @var mixed $Code
		 */
		public static $Code;

		// Properties that are calculated based on the error information above
		public static $FileLinesArray;
		public static $MessageBody;

		// Static Properties that can be optionally set
		public static $RenderedPage;
		public static $ErrorAttributeArray = array();
		public static $AdditionalMessage;

		// Other Properties
		public static $DateTimeOfError;
		public static $FileNameOfError;
		public static $IsoDateTimeOfError;

		public static $CliReportWidth = 138;

		/**
		 * Optional: called by SaveToErrorLog() after every error is logged, as
		 *     callback(array $metadata, string $filePath)
		 * where $metadata is GetMetadata() -- e.g. to also write the error out as a structured log line.
		 * Anything it throws is caught and ignored: it can never break error handling.
		 * @var callable|null $ErrorLoggedCallback
		 */
		public static $ErrorLoggedCallback = null;

		/**
		 * The JSON of a logged error file sits between these two (see GetErrorDataScript()).  It is encoded
		 * with JSON_HEX_TAG, so it can never contain a "<" -- and the first "</script>" after the start is
		 * always the end of it.
		 */
		const DataScriptStart = '<script type="application/json" id="qcodo-error-data">';
		const DataScriptEnd = '</script>';

		/**
		 * Version of the JSON structure, as its "version" property
		 */
		const MetadataVersion = 2;

		/**
		 * Lines of the source file shown on either side of the error's line
		 */
		const SourceListingContext = 5;

		/**
		 * Whether Run() (i.e. Qcodo's own error/exception handling) is under way -- as opposed to an
		 * application generating and logging a dump standalone (see GenerateDump())
		 * @var boolean $blnRunning
		 */
		protected static $blnRunning = false;

		protected static function Run() {
			QErrorHandler::$blnRunning = true;

			// Get the RenderedPage (if applicable)
			if (ob_get_length()) {
				QErrorHandler::$RenderedPage = ob_get_contents();
				ob_clean();
			}

			while (ob_get_level()) ob_end_clean();

			// Calculate the supporting properties (FileLinesArray, MessageBody, DateTime, log filename, etc.)
			QErrorHandler::CalculateProperties();

			$blnConsoleModeFlag = QApplicationBase::$application->consoleModeFlag;
			if (!$blnConsoleModeFlag) header("HTTP/1.1 500 Internal Server Error");

			// Generate the Error Dump: the self-contained HTML page, or for the CLI, the text report
			$strDumpContent = QErrorHandler::GenerateDump($blnConsoleModeFlag);

			// Output the dump so it gets displayed to the user (unless a friendly error page overrides it below)
			if (!ob_get_level()) ob_start();
			print($strDumpContent);

			// Do We Log???  (Always as the HTML page, even for the CLI)
			if (defined('__ERROR_LOG__') && __ERROR_LOG__ && defined('ERROR_LOG_FLAG') && ERROR_LOG_FLAG) {
				QErrorHandler::SaveToErrorLog($blnConsoleModeFlag ? QErrorHandler::GenerateDump(false) : $strDumpContent);
			}

			if (defined('ERROR_FRIENDLY_PAGE_PATH') && ERROR_FRIENDLY_PAGE_PATH && !$blnConsoleModeFlag) {
				// Reset the Buffer
				while(ob_get_level()) ob_end_clean();
				require(ERROR_FRIENDLY_PAGE_PATH);
			}

			exit();
		}

		/**
		 * Calculates the supporting properties (derived from the base error information) that the
		 * error dump templates depend on: the FileLinesArray, the MessageBody, the date/time of the
		 * error, and -- if we are logging -- the filename to log the error under.
		 */
		protected static function CalculateProperties() {
			// Setup the FileLinesArray
			if (is_file(QErrorHandler::$Filename))
				QErrorHandler::$FileLinesArray = file(QErrorHandler::$Filename);
			else if (strpos(QErrorHandler::$Filename, 'eval()') !== false)
				QErrorHandler::$FileLinesArray = array('File listing unavailable; eval()\'d code');
			else
				QErrorHandler::$FileLinesArray = array('File Not Found: ' . QErrorHandler::$Filename);

			// Set up the MessageBody (HTML -- kept for applications that use it; the error page itself
			// renders the message from the JSON)
			if (QErrorHandler::$AdditionalMessage)
				QErrorHandler::$MessageBody = htmlentities(QErrorHandler::$AdditionalMessage) . '<br/>' . htmlentities(QErrorHandler::$Message);
			else
				QErrorHandler::$MessageBody = htmlentities(QErrorHandler::$Message);
			QErrorHandler::$MessageBody = str_replace(" ", "&nbsp;", str_replace("\n", "<br/>\n", QErrorHandler::$MessageBody));
			QErrorHandler::$MessageBody = str_replace(":&nbsp;", ": ", QErrorHandler::$MessageBody);

			// Figure Out DateTime (and if we are logging, the filename of the error log)
			$strMicrotime = microtime();
			$strParts = explode(' ', $strMicrotime);
			$strMicrotime = substr($strParts[0], 2);
			$intTimestamp = $strParts[1];
			QErrorHandler::$DateTimeOfError = date('l, F j Y, g:i:s.' . $strMicrotime . ' A T', $intTimestamp);
			// ISO 8601, always in UTC, to the millisecond (e.g. 2026-11-04T21:32:17.935Z)
			QErrorHandler::$IsoDateTimeOfError = gmdate('Y-m-d\TH:i:s', $intTimestamp) . '.' . substr($strMicrotime, 0, 3) . 'Z';
			if (defined('__ERROR_LOG__') && __ERROR_LOG__ && defined('ERROR_LOG_FLAG') && ERROR_LOG_FLAG)
				QErrorHandler::$FileNameOfError = sprintf('qcodo_error_%s_%s.html', date('Y-m-d_His', $intTimestamp), $strMicrotime);
		}

		/**
		 * Clears every property describing the error, so that a dump generated standalone (see
		 * GenerateDump()) doesn't leave QErrorHandler looking as if an error were being handled -- which
		 * would make HandleError() / HandleThrowable() ignore any later error in the same request.
		 */
		protected static function ResetState() {
			QErrorHandler::$Type = null;
			QErrorHandler::$Message = null;
			QErrorHandler::$ObjectType = null;
			QErrorHandler::$Filename = null;
			QErrorHandler::$LineNumber = null;
			QErrorHandler::$StackTrace = null;
			QErrorHandler::$Code = null;
			QErrorHandler::$FileLinesArray = null;
			QErrorHandler::$MessageBody = null;
			QErrorHandler::$RenderedPage = null;
			QErrorHandler::$ErrorAttributeArray = array();
			QErrorHandler::$AdditionalMessage = null;
			QErrorHandler::$DateTimeOfError = null;
			QErrorHandler::$FileNameOfError = null;
			QErrorHandler::$IsoDateTimeOfError = null;
		}

		/**
		 * Populates the base QErrorHandler properties from a given Throwable/Exception. This is the
		 * same setup performed by HandleThrowableOrException(), factored out so that the dump can also
		 * be generated standalone (see GenerateDump()).
		 * @param Throwable|Exception $objException
		 */
		protected static function SetupFromException($objException) {
			QErrorHandler::$Type = 'Exception';
			$objReflection = new ReflectionObject($objException);
			QErrorHandler::$Message = $objException->getMessage();
			QErrorHandler::$ObjectType = $objReflection->getName();
			QErrorHandler::$Filename = $objException->getFile();
			QErrorHandler::$LineNumber = $objException->getLine();
			QErrorHandler::$StackTrace = trim($objException->getTraceAsString());
			QErrorHandler::$Code = $objException->getCode();

			// Special Setup for Database Exceptions
			if ($objException instanceof QDatabaseExceptionBase) {
				QErrorHandler::$ErrorAttributeArray[] = new QErrorAttribute('Database Error Number', $objException->ErrorNumber, false);

				if ($objException->Query) {
					QErrorHandler::$ErrorAttributeArray[] = new QErrorAttribute('Query', $objException->Query, true);
				}
			}

			// Sepcial Setup for DataBind Exceptions
			if ($objException instanceof QDataBindException) {
				if ($objException->Query) {
					QErrorHandler::$ErrorAttributeArray[] = new QErrorAttribute('Query', $objException->Query, true);
				}
			}
		}

		/**
		 * Generates and returns the error dump as a string: the self-contained HTML page (see
		 * assets/error_dump.inc.php), or for the CLI, the text report (assets/error_dump_cli.inc.php).
		 *
		 * Normally this is called from within Run() after the QErrorHandler properties have already
		 * been set up. However, if a Throwable/Exception is passed in, this will first populate all of
		 * the QErrorHandler properties from it, allowing the dump to be generated standalone from
		 * anywhere, e.g.:
		 *
		 *     $dump = QErrorHandler::GenerateDump(false, $exception);
		 *     QErrorHandler::SaveToErrorLog($dump);
		 *
		 * (SaveToErrorLog() then clears those properties again, so that later errors are still handled.)
		 *
		 * @param boolean $blnConsoleModeFlag whether to generate the CLI text report (vs. the HTML page)
		 * @param Throwable|Exception|null $objException optional exception to populate the dump from
		 * @return string the generated dump content
		 */
		public static function GenerateDump($blnConsoleModeFlag, $objException = null) {
			// If an exception was passed in, then this is being called standalone (i.e. outside of the
			// normal Run() flow), so populate all of the QErrorHandler properties from it first.
			if (!is_null($objException)) {
				if (!QErrorHandler::$blnRunning) QErrorHandler::ResetState();
				QErrorHandler::SetupFromException($objException);
				QErrorHandler::CalculateProperties();
			}

			// Generate the Error Dump into an output buffer and return it
			ob_start();
			if ($blnConsoleModeFlag)
				require(__QCODO_CORE__ . '/assets/error_dump_cli.inc.php');
			else
				require(__QCODO_CORE__ . '/assets/error_dump.inc.php');
			return ob_get_clean();
		}

		/**
		 * Logs the given dump content to a file in __ERROR_LOG__, using the calculated FileNameOfError,
		 * and then calls the ErrorLoggedCallback (if set).
		 * @param string $strDumpContent the dump content to log (e.g. the return value of GenerateDump())
		 */
		public static function SaveToErrorLog($strDumpContent) {
			QApplicationBase::$application->makeDirectory(__ERROR_LOG__, 0777);
			$strFileName = sprintf('%s/%s', __ERROR_LOG__, QErrorHandler::$FileNameOfError);
			file_put_contents($strFileName, $strDumpContent);
			@chmod($strFileName, 0666);

			if (QErrorHandler::$ErrorLoggedCallback) {
				try {
					call_user_func(QErrorHandler::$ErrorLoggedCallback, QErrorHandler::GetMetadata(), $strFileName);
				} catch (Throwable $objThrowable) {
					// Never let the callback break error handling
				}
			}

			// Logged standalone (outside of Run()): don't leave the error's properties set
			if (!QErrorHandler::$blnRunning) QErrorHandler::ResetState();
		}

		/**
		 * The summary of the error currently being handled (CalculateProperties() must have run): what the
		 * error log viewer lists, and what ErrorLoggedCallback is given.  GetErrorData() adds the details.
		 *
		 * Always present: valid, version, type, objectType, code, title, additionalMessage, datetime,
		 * isoDateTime, filename, sourceFile, sourceLine, stackTrace, attributes, consoleMode, script, server
		 * and agent.  For a web request also: httpMethod, requestUri, httpHost, clientIp and requestId
		 * (Apache's mod_unique_id UNIQUE_ID, if enabled).  Anything not known is null.
		 *
		 * script / server / agent: for a web request, the script (or for a web service, the request's path),
		 * SERVER_NAME and User-Agent; for the CLI, "PHP CLI <script>", the working directory and the user it
		 * ran as.
		 * @param boolean|null $blnConsoleModeFlag whether the error happened in the CLI; null to work it out
		 * @return array
		 */
		public static function GetMetadata($blnConsoleModeFlag = null) {
			if (is_null($blnConsoleModeFlag)) $blnConsoleModeFlag = QErrorHandler::IsConsoleMode();

			$strAttributeArray = array();
			foreach (QErrorHandler::$ErrorAttributeArray as $objErrorAttribute) {
				$strAttributeArray[] = array(
					'label' => $objErrorAttribute->Label,
					'contents' => (is_scalar($objErrorAttribute->Contents) || is_null($objErrorAttribute->Contents)) ?
						$objErrorAttribute->Contents : QErrorHandler::VarExport($objErrorAttribute->Contents, false),
					'multiLine' => (boolean) $objErrorAttribute->MultiLine
				);
			}

			$mixMetadataArray = array(
				'valid' => true,
				'version' => QErrorHandler::MetadataVersion,
				'type' => QErrorHandler::$Type,
				'objectType' => QErrorHandler::$ObjectType,
				'code' => (is_null(QErrorHandler::$Code) || is_scalar(QErrorHandler::$Code)) ? QErrorHandler::$Code : (string) QErrorHandler::$Code,
				'title' => QErrorHandler::$Message,
				'additionalMessage' => QErrorHandler::$AdditionalMessage ? QErrorHandler::$AdditionalMessage : null,
				'datetime' => QErrorHandler::$DateTimeOfError,
				'isoDateTime' => QErrorHandler::$IsoDateTimeOfError,
				'filename' => QErrorHandler::$FileNameOfError,
				'sourceFile' => QErrorHandler::$Filename,
				'sourceLine' => QErrorHandler::$LineNumber,
				'stackTrace' => QErrorHandler::$StackTrace,
				'attributes' => $strAttributeArray,
				'consoleMode' => (boolean) $blnConsoleModeFlag
			);

			if ($blnConsoleModeFlag) {
				$mixMetadataArray['script'] = 'PHP CLI ' . (class_exists('QApplicationBase', false) && QApplicationBase::$application ? QApplicationBase::$application->scriptName : '');
				$mixMetadataArray['server'] = QErrorHandler::ServerValue('PWD');
				$mixMetadataArray['agent'] = QErrorHandler::ServerValue('USER');
			} else {
				$objHttpRequest = QErrorHandler::GetWebServiceHttpRequest();
				$mixMetadataArray['script'] = ($objHttpRequest && isset($objHttpRequest->path)) ? (string) $objHttpRequest->path : QErrorHandler::ServerValue('PHP_SELF');
				$mixMetadataArray['server'] = QErrorHandler::ServerValue('SERVER_NAME');
				$mixMetadataArray['agent'] = QErrorHandler::ServerValue('HTTP_USER_AGENT');
				$mixMetadataArray['httpMethod'] = QErrorHandler::ServerValue('REQUEST_METHOD');
				$mixMetadataArray['requestUri'] = QErrorHandler::ServerValue('REQUEST_URI');
				$mixMetadataArray['httpHost'] = QErrorHandler::ServerValue('HTTP_HOST');
				$mixMetadataArray['clientIp'] = QErrorHandler::ServerValue('REMOTE_ADDR');
				// Apache names it REDIRECT_UNIQUE_ID after an internal redirect (e.g. a mod_rewrite rule)
				$mixMetadataArray['requestId'] = QErrorHandler::ServerValue('UNIQUE_ID');
				if (is_null($mixMetadataArray['requestId'])) $mixMetadataArray['requestId'] = QErrorHandler::ServerValue('REDIRECT_UNIQUE_ID');
			}

			return $mixMetadataArray;
		}

		/**
		 * ALL of the data of the error currently being handled: GetMetadata(), plus a "details" object with
		 * everything else the error page shows --
		 *   environment     phpVersion, zendVersion, qcodoVersion, operatingSystem, serverSoftware, serverName,
		 *                   httpUserAgent, workingDirectory, runAsUser
		 *   sourceListing   the lines around the error: [{line, text, highlight}]
		 *   renderedPage    the output the page had produced before the error, or null
		 *   globals         a dump of every global variable: [{name, dump}]
		 * @param boolean|null $blnConsoleModeFlag whether the error happened in the CLI; null to work it out
		 * @return array
		 */
		public static function GetErrorData($blnConsoleModeFlag = null) {
			$mixDataArray = QErrorHandler::GetMetadata($blnConsoleModeFlag);
			$mixDataArray['details'] = array(
				'environment' => array(
					'phpVersion' => PHP_VERSION,
					'zendVersion' => zend_version(),
					'qcodoVersion' => defined('QCODO_VERSION') ? QCODO_VERSION : null,
					'operatingSystem' => QErrorHandler::ServerValue('OS'),
					'serverSoftware' => QErrorHandler::ServerValue('SERVER_SOFTWARE'),
					'serverName' => QErrorHandler::ServerValue('SERVER_NAME'),
					'httpUserAgent' => QErrorHandler::ServerValue('HTTP_USER_AGENT'),
					'workingDirectory' => QErrorHandler::ServerValue('PWD'),
					'runAsUser' => QErrorHandler::ServerValue('USER')
				),
				'sourceListing' => QErrorHandler::GetSourceListing(),
				'renderedPage' => isset(QErrorHandler::$RenderedPage) ? (string) QErrorHandler::$RenderedPage : null,
				'globals' => QErrorHandler::GetGlobalsDump()
			);
			return $mixDataArray;
		}

		/**
		 * GetErrorData() as the JSON <script> block that a logged error file embeds (see DataScriptStart)
		 * @return string
		 */
		public static function GetErrorDataScript() {
			return QErrorHandler::DataScriptStart . QErrorHandler::EncodeJson(QErrorHandler::GetErrorData()) . QErrorHandler::DataScriptEnd;
		}

		/**
		 * JSON_HEX_TAG: no "<" or ">" in the JSON, so it can never close the <script> it sits in.  An error
		 * can hold anything (e.g. invalid UTF-8 from a database), so substitute rather than fail.
		 * @param mixed $mixData
		 * @return string
		 */
		public static function EncodeJson($mixData) {
			return json_encode($mixData, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
		}

		/**
		 * @return array the lines of the source file around the error's line: [{line, text, highlight}]
		 */
		protected static function GetSourceListing() {
			$strLineArray = is_array(QErrorHandler::$FileLinesArray) ? QErrorHandler::$FileLinesArray : array();
			$intErrorLine = (integer) QErrorHandler::$LineNumber;

			$objListingArray = array();
			$intFirst = max(1, $intErrorLine - QErrorHandler::SourceListingContext);
			$intLast = min(count($strLineArray), $intErrorLine + QErrorHandler::SourceListingContext);
			for ($intLine = $intFirst; $intLine <= $intLast; $intLine++) {
				$objListingArray[] = array(
					'line' => $intLine,
					'text' => rtrim($strLineArray[$intLine - 1], "\r\n"),
					'highlight' => ($intLine == $intErrorLine)
				);
			}

			// e.g. "File Not Found: ...": nothing around the line to show, so show what there is
			if (!count($objListingArray) && count($strLineArray))
				$objListingArray[] = array('line' => null, 'text' => rtrim($strLineArray[0], "\r\n"), 'highlight' => false);

			return $objListingArray;
		}

		/**
		 * @return array a dump of every global variable (and the web service's HttpRequest): [{name, dump}]
		 */
		protected static function GetGlobalsDump() {
			$mixVariableArray = array();
			foreach ($GLOBALS as $strKey => $mixValue) {
				if ($strKey === 'GLOBALS') continue;
				$mixVariableArray[$strKey] = $mixValue;
			}
			$objHttpRequest = QErrorHandler::GetWebServiceHttpRequest();
			if ($objHttpRequest) $mixVariableArray['WebService_HttpRequest'] = $objHttpRequest;

			$strKeyArray = array_keys($mixVariableArray);
			sort($strKeyArray);

			$objDumpArray = array();
			foreach ($strKeyArray as $strKey) {
				if ((strpos($strKey, '__exc_') !== false) || (strpos($strKey, '_DATE_') !== false)) continue;

				try {
					if (($strKey == 'HTTP_SESSION_VARS') || ($strKey == '_SESSION')) {
						// QForm state is large and of no use here
						$mixSessionArray = array();
						foreach ($mixVariableArray[$strKey] as $strSessionKey => $mixSessionValue) {
							if (strpos($strSessionKey, 'qform') !== 0)
								$mixSessionArray[$strSessionKey] = $mixSessionValue;
						}
						$strDump = var_export($mixSessionArray, true);
					} else {
						$strDump = QErrorHandler::VarExport($mixVariableArray[$strKey], false);
					}
				} catch (Throwable $objThrowable) {
					$strDump = 'Unable to dump this variable: ' . $objThrowable->getMessage();
				}

				$objDumpArray[] = array('name' => (string) $strKey, 'dump' => $strDump);
			}

			return $objDumpArray;
		}

		/**
		 * @return object|null the HttpRequest of the web service being run (if any)
		 */
		protected static function GetWebServiceHttpRequest() {
			// Only if the web service handler is already loaded: don't autoload anything while handling an error
			if (class_exists('\Qcodo\Handlers\WebService', false) && \Qcodo\Handlers\WebService::$HttpRequest)
				return \Qcodo\Handlers\WebService::$HttpRequest;
			return null;
		}

		/**
		 * @return boolean whether we are running in the CLI
		 */
		protected static function IsConsoleMode() {
			if (class_exists('QApplicationBase', false) && QApplicationBase::$application)
				return (boolean) QApplicationBase::$application->consoleModeFlag;
			return (PHP_SAPI == 'cli');
		}

		/**
		 * @param string $strKey
		 * @return string|null the value of $_SERVER[$strKey], or null if it is not set
		 */
		protected static function ServerValue($strKey) {
			return (array_key_exists($strKey, $_SERVER) && ($_SERVER[$strKey] !== '')) ? (string) $_SERVER[$strKey] : null;
		}

		public static function PrepDataForScript($strData) {
			$strData = str_replace("\\", "\\\\", $strData);
			$strData = str_replace("\n", "\\n", $strData);
			$strData = str_replace("\r", "\\r", $strData);
			$strData = str_replace("\"", "&quot;", $strData);
			$strData = str_ireplace("</script>", "&lt/script&gt", $strData);
			return $strData;
		}

		public static function HandleThrowable(Throwable $objThrowable) {
			self::HandleThrowableOrException($objThrowable);
		}

		public static function HandleException(Exception $objException) {
			self::HandleThrowableOrException($objException);
		}

		protected static function HandleThrowableOrException($objException) {
			// If we still have access to QApplicationBase, set the error flag on the Application
			if (class_exists('QApplicationBase'))
				QApplicationBase::$application->errorFlag = true;

			// If we are currently dealing with reporting an error, don't go on
			if (QErrorHandler::$Type)
				return;

			// Setup the QErrorHandler Object from the Exception
			QErrorHandler::SetupFromException($objException);

			QErrorHandler::Run();
		}



		public static function HandleError($intErrorNumber, $strErrorString, $strErrorFile, $intErrorLine) {
			// If a command is called with "@", then we should return
			if (error_reporting() == 0)
				return;

			if (!($intErrorNumber & error_reporting()))
				return;

			// If we still have access to QApplicationBase, set the error flag on the Application
			if (class_exists('QApplicationBase'))
				QApplicationBase::$application->errorFlag = true;

			// If we are currently dealing with reporting an error, don't go on
			if (QErrorHandler::$Type)
				return;

			// Setup the QErrorHandler Object
			QErrorHandler::$Type = 'Error';
			QErrorHandler::$Message = $strErrorString;
			QErrorHandler::$Filename = $strErrorFile;
			QErrorHandler::$LineNumber = $intErrorLine;
			QErrorHandler::$Code = null;

			switch ($intErrorNumber) {
				case E_ERROR:
					QErrorHandler::$ObjectType = 'E_ERROR';
					break;
				case E_WARNING:
					QErrorHandler::$ObjectType = 'E_WARNING';
					break;
				case E_PARSE:
					QErrorHandler::$ObjectType = 'E_PARSE';
					break;
				case E_NOTICE:
					QErrorHandler::$ObjectType = 'E_NOTICE';
					break;
				case E_STRICT:
					QErrorHandler::$ObjectType = 'E_STRICT';
					break;
				case E_CORE_ERROR:
					QErrorHandler::$ObjectType = 'E_CORE_ERROR';
					break;
				case E_CORE_WARNING:
					QErrorHandler::$ObjectType = 'E_CORE_WARNING';
					break;
				case E_COMPILE_ERROR:
					QErrorHandler::$ObjectType = 'E_COMPILE_ERROR';
					break;
				case E_COMPILE_WARNING:
					QErrorHandler::$ObjectType = 'E_COMPILE_WARNING';
					break;
				case E_USER_ERROR:
					QErrorHandler::$ObjectType = 'E_USER_ERROR';
					break;
				case E_USER_WARNING:
					QErrorHandler::$ObjectType = 'E_USER_WARNING';
					break;
				case E_USER_NOTICE:
					QErrorHandler::$ObjectType = 'E_USER_NOTICE';
					break;
				case E_DEPRECATED:
					QErrorHandler::$ObjectType = 'E_DEPRECATED';
					break;
				case E_USER_DEPRECATED:
					QErrorHandler::$ObjectType = 'E_USER_DEPRECATED';
					break;
				case E_RECOVERABLE_ERROR:
					QErrorHandler::$ObjectType = 'E_RECOVERABLE_ERROR';
					break;
				default:
					QErrorHandler::$ObjectType = 'Unknown';
					break;
			}

			// Setup the Stack Trace
			QErrorHandler::$StackTrace = "";
			$objBackTrace = debug_backtrace();
			for ($intIndex = 0; $intIndex < count($objBackTrace); $intIndex++) {
				$objItem = $objBackTrace[$intIndex];

				$strKeyFile = (array_key_exists('file', $objItem)) ? $objItem['file'] : '';
				$strKeyLine = (array_key_exists('line', $objItem)) ? $objItem['line'] : '';
				$strKeyClass = (array_key_exists('class', $objItem)) ? $objItem['class'] : '';
				$strKeyType = (array_key_exists('type', $objItem)) ? $objItem['type'] : '';
				$strKeyFunction = (array_key_exists('function', $objItem)) ? $objItem['function'] : '';

				QErrorHandler::$StackTrace .= sprintf("#%s %s(%s): %s%s%s()\n",
					$intIndex,
					$strKeyFile,
					$strKeyLine,
					$strKeyClass,
					$strKeyType,
					$strKeyFunction);
			}

			QErrorHandler::Run();
		}

		/**
		 * A modified version of var_export to use var_dump via the output buffer, which
		 * can better handle recursive structures.
		 * @param mixed $mixData
		 * @param boolean $blnHtmlEntities
		 * @return string
		 */
		public static function VarExport($mixData, $blnHtmlEntities = true) {
			if (($mixData instanceof QForm) || ($mixData instanceof QControl))
				$mixData->PrepForVarExport();
			ob_start();
			var_dump($mixData);

			$strToReturn = ob_get_clean();

			if ($blnHtmlEntities) {
				if (!extension_loaded('xdebug')) $strToReturn = htmlentities($strToReturn);
			} else {
				if (extension_loaded('xdebug')) $strToReturn = strip_tags(html_entity_decode($strToReturn));
			}

			return $strToReturn;
		}
	}

	class QErrorAttribute {
		public $Label;
		public $Contents;
		public $MultiLine;

		public function __construct($strLabel, $strContents, $blnMultiLine) {
			$this->Label = $strLabel;
			$this->Contents = $strContents;
			$this->MultiLine = $blnMultiLine;
		}
	}
