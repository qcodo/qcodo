<?php
	/**
	 * Qcodo Error Dump: a self-contained HTML page.
	 *
	 * ALL of the error's data is embedded as JSON (QErrorHandler::GetErrorDataScript(), i.e.
	 * <script type="application/json" id="qcodo-error-data">), and the inline script below renders the page
	 * from it -- with the same look and layout as the error page has always had.  Nothing here depends on
	 * anything outside this file, so a logged error can be opened anywhere.  The script only ever sets text
	 * (textContent), never HTML, so nothing in an error can inject markup.  (No <!DOCTYPE>, as before: the page is
	 * laid out exactly as it always has been.)
	 */
	$__exc_StrTitle = htmlspecialchars(sprintf('PHP %s - %s', QErrorHandler::$Type, QErrorHandler::$Message), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?><html>
	<head>
		<meta charset="utf-8">
		<meta name="robots" content="noindex, nofollow">
		<title><?php print($__exc_StrTitle); ?></title>
		<style>
			body { font-family: 'Arial', 'Helvetica', 'sans-serif'; font-size: 11px; margin: 0; background-color: #ffffff; }
			a:link, a:visited { text-decoration: none; }
			a:hover { text-decoration: underline; }
			pre { font-family: 'Lucida Console', 'Courier New', 'Courier', 'monospaced'; font-size: 11px; line-height: 13px; }
			.page { padding: 10px; }
			.headingLeft { background-color: #440066; color: #ffffff; padding: 10px 0px 10px 10px; font-family: 'Verdana', 'Arial', 'Helvetica', 'sans-serif'; font-size: 18px; font-weight: bold; width: 70%; vertical-align: middle; }
			.headingLeftSmall { font-size: 10px; }
			.headingRight { background-color: #440066; color: #ffffff; padding: 0px 10px 10px 10px; font-family: 'Verdana', 'Arial', 'Helvetica', 'sans-serif'; font-size: 10px; width: 30%; vertical-align: middle; text-align: right; }
			.title { font-family: 'Verdana', 'Arial', 'Helvetica', 'sans-serif'; font-size: 19px; font-style: italic; color: #330055; white-space: pre-wrap; }
			.code { background-color: #f4eeff; padding: 1px 10px 1px 10px; }
			.highlight { color: #f00; }
			details.globals { margin: 0 0 12px 0; }
			details.globals summary { cursor: pointer; font-weight: bold; }
			details.globals details { margin: 4px 0 4px 16px; }
			details.globals details summary { font-weight: normal; font-family: 'Lucida Console', 'Courier New', 'Courier', 'monospaced'; font-size: 11px; }
			details.globals .code { padding: 6px 10px; margin: 6px 0; }
			details.globals pre { margin: 0; white-space: pre-wrap; word-break: break-word; }
		</style>
	</head>
	<body>
	<div id="qcodo-error"><noscript><div class="page"><span class="title"><?php print($__exc_StrTitle); ?></span><br/><br/>This error report renders itself with JavaScript: please enable it to view the report.</div></noscript></div>
	<?php print(QErrorHandler::GetErrorDataScript()); ?>

	<script>
		(function () {
			var data;
			try {
				data = JSON.parse(document.getElementById('qcodo-error-data').textContent);
			} catch (e) {
				document.getElementById('qcodo-error').textContent = 'This error report\'s data could not be read: ' + e.message;
				return;
			}
			var details = data.details || {};
			var environment = details.environment || {};
			var nbsp = ' ';

			// Creates an element: el('div', {className: 'x'}, ['text', otherElement, ...]).  Text only, never HTML.
			function el(tag, properties, children) {
				var element = document.createElement(tag);
				if (properties) for (var key in properties) if (properties.hasOwnProperty(key)) element[key] = properties[key];
				(children || []).forEach(function (child) {
					if ((child === null) || (child === undefined) || (child === false)) return;
					element.appendChild((typeof child === 'object') ? child : document.createTextNode(String(child)));
				});
				return element;
			}
			function text(value) { return ((value === null) || (value === undefined)) ? '' : String(value); }
			function present(value) { return (value !== null) && (value !== undefined) && (value !== ''); }
			function br() { return el('br'); }
			function bold(label) { return el('b', null, [label]); }
			// A link that runs the given function
			function link(label, onClick) {
				var a = el('a', {href: '#'}, [label]);
				a.onclick = function () { onClick(); return false; };
				return a;
			}
			// A "Show/Hide" link for the given element
			function toggle(element) {
				return link('Show/Hide', function () { element.style.display = element.style.display ? '' : 'none'; });
			}
			function code(content) {
				return el('div', {className: 'code'}, [el('pre', null, [content])]);
			}

			var type = data.type || 'Error';
			document.title = 'PHP ' + type + ' - ' + text(data.title);

			var root = document.getElementById('qcodo-error');
			root.textContent = '';

			// Heading: where it happened, and the environment it happened in
			var environmentCell = el('td', {className: 'headingRight', noWrap: true}, [
				bold('PHP Version:'), ' ' + text(environment.phpVersion) + ';' + nbsp + nbsp,
				bold('Zend Engine Version:'), ' ' + text(environment.zendVersion) + ';' + nbsp + nbsp,
				bold('Qcodo Version:'), ' ' + text(environment.qcodoVersion), br()
			]);
			if (present(environment.operatingSystem))
				[bold('Operating System:'), ' ' + environment.operatingSystem + ';' + nbsp + nbsp].forEach(function (node) { environmentCell.appendChild(typeof node === 'object' ? node : document.createTextNode(node)); });
			(data.consoleMode ?
				[bold('Working Directory:'), ' ' + text(environment.workingDirectory) + ';' + nbsp + nbsp, bold('Run As User:'), ' ' + text(environment.runAsUser)] :
				[bold('Application:'), ' ' + text(environment.serverSoftware) + ';' + nbsp + nbsp, bold('Server Name:'), ' ' + text(environment.serverName), br(),
					bold('HTTP User Agent:'), ' ' + text(environment.httpUserAgent)]
			).forEach(function (node) { environmentCell.appendChild(typeof node === 'object' ? node : document.createTextNode(node)); });

			root.appendChild(el('table', {border: '0', cellSpacing: '0', width: '100%'}, [el('tbody', null, [el('tr', null, [
				el('td', {className: 'headingLeft', noWrap: true}, [
					el('span', {className: 'headingLeftSmall'}, [type + (data.consoleMode ? ' in PHP CLI Script' : ' in PHP Script'), br()]),
					text(data.script)
				]),
				environmentCell
			])])]));

			var page = el('div', {className: 'page'});
			root.appendChild(page);
			function append() { for (var i = 0; i < arguments.length; i++) if (arguments[i]) page.appendChild(typeof arguments[i] === 'object' ? arguments[i] : document.createTextNode(arguments[i])); }

			// The message
			append(el('span', {className: 'title'}, [present(data.additionalMessage) ? data.additionalMessage + '\n' + text(data.title) : text(data.title)]), br());

			// Type (and the exception's code, if it has one)
			append(bold(type + ' Type:'), nbsp + nbsp + ' ' + text(data.objectType));
			if (present(data.code) && (data.code !== 0) && (data.code !== '0'))
				append(' ' + nbsp + nbsp + nbsp + nbsp, bold('Code:'), nbsp + nbsp + ' ' + text(data.code));
			append(br(), br());

			if (present(details.renderedPage)) {
				append(bold('Rendered Page:'), nbsp + nbsp, link('Click here', function () {
					// Shown in a new window, as HTML (but its scripts are not run)
					var renderWindow = window.open('', '_blank');
					if (renderWindow) renderWindow.document.body.innerHTML = details.renderedPage;
				}), ' to view contents able to be rendered', br(), br());
			}

			// Source file, with the lines around the error
			append(bold('Source File:'), nbsp + nbsp + ' ' + text(data.sourceFile) + ' ' + nbsp + nbsp + nbsp + nbsp, bold('Line:'), nbsp + nbsp + ' ' + text(data.sourceLine), br(), br());
			var listing = el('pre');
			(details.sourceListing || []).forEach(function (line) {
				var lineText = (present(line.line) ? 'Line ' + line.line + ':    ' : '') + text(line.text) + '\n';
				listing.appendChild(line.highlight ? el('span', {className: 'highlight'}, [lineText]) : document.createTextNode(lineText));
			});
			append(el('div', {className: 'code'}, [listing]), br());

			// Attributes (e.g. the database error number, and the query)
			(data.attributes || []).forEach(function (attribute) {
				append(bold(text(attribute.label) + ':'), nbsp + nbsp + ' ');
				if (attribute.multiLine) {
					var contents = code(text(attribute.contents));
					contents.style.display = 'none';
					append(toggle(contents), br(), br(), contents, br());
				} else {
					append(text(attribute.contents), br(), br());
				}
			});

			// Call stack
			append(bold('Call Stack:'), br(), br(), code(text(data.stackTrace)), br());

			// Every global variable: the whole list collapses, and so does each variable's dump (shown in place)
			var globals = el('details', {className: 'globals'}, [el('summary', null, ['Global Variables Dump'])]);
			(details.globals || []).forEach(function (variable) {
				globals.appendChild(el('details', null, [el('summary', null, [text(variable.name)]), code(text(variable.dump))]));
			});
			append(globals);

			append(el('hr', {width: '100%', size: '1', color: '#dddddd'}));
			append(el('center', null, [el('em', null, [
				type + ' Report Generated:' + nbsp + nbsp + text(data.datetime || data.isoDateTime), br(),
				present(data.filename) ? type + ' Report Logged:' + nbsp + nbsp + data.filename : type + ' Report NOT Logged'
			])]));
		})();
	</script>
	</body>
</html>
<?php unset($__exc_StrTitle); ?>
