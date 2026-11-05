<?php
	/**
	 * Qcodo Error Dump: a self-contained HTML page.
	 *
	 * ALL of the error's data is embedded as JSON (QErrorHandler::GetErrorDataScript(), i.e.
	 * <script type="application/json" id="qcodo-error-data">), and the inline script below renders the page
	 * from it.  Nothing here depends on anything outside this file, so a logged error can be opened anywhere.
	 * The script only ever sets text (textContent), never HTML, so nothing in an error can inject markup.
	 */
	$__exc_StrTitle = htmlspecialchars(sprintf('PHP %s - %s', QErrorHandler::$Type, QErrorHandler::$Message), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?><!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<title><?php print($__exc_StrTitle); ?></title>
	<style>
		body { margin: 0; background: #fff; color: #222; font-family: Arial, Helvetica, sans-serif; font-size: 12px; }
		pre, code { font-family: 'Lucida Console', 'Courier New', Courier, monospace; font-size: 11px; line-height: 14px; }
		pre { margin: 0; white-space: pre-wrap; word-break: break-word; }
		a { color: #440066; }
		.heading { display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; align-items: center; background: #440066; color: #fff; padding: 10px; }
		.heading .script { font-family: Verdana, Arial, Helvetica, sans-serif; font-size: 18px; font-weight: bold; word-break: break-all; }
		.heading .small { font-size: 10px; font-weight: normal; display: block; }
		.heading .environment { font-family: Verdana, Arial, Helvetica, sans-serif; font-size: 10px; text-align: right; }
		.page { padding: 10px; }
		.title { font-family: Verdana, Arial, Helvetica, sans-serif; font-size: 19px; font-style: italic; color: #330055; white-space: pre-wrap; word-break: break-word; margin: 0 0 10px 0; }
		.field { margin: 0 0 12px 0; }
		.field b { margin-right: 6px; }
		.code { background: #f4eeff; padding: 6px 10px; margin: 6px 0 12px 0; overflow-x: auto; }
		.highlight { color: #f00; }
		details { margin: 0 0 12px 0; }
		details summary { cursor: pointer; font-weight: bold; }
		details details { margin: 4px 0 4px 16px; }
		details details summary { font-weight: normal; font-family: 'Lucida Console', 'Courier New', Courier, monospace; font-size: 11px; }
		.footer { border-top: 1px solid #ddd; margin-top: 10px; padding-top: 8px; text-align: center; font-style: italic; }
		.noscript { padding: 10px; }
	</style>
</head>
<body>
	<div id="qcodo-error"><noscript><div class="noscript"><b><?php print($__exc_StrTitle); ?></b><br/>This error report renders itself with JavaScript: please enable it to view the report.</div></noscript></div>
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
			function present(value) { return (value !== null) && (value !== undefined) && (value !== ''); }
			// "Label: value", or nothing if there is no value
			function field(label, value) {
				return present(value) ? el('div', {className: 'field'}, [el('b', null, [label + ':']), String(value)]) : null;
			}
			// A collapsible section
			function section(label, content, open) {
				return el('details', {open: !!open}, [el('summary', null, [label]), content]);
			}
			function code(text) {
				return el('div', {className: 'code'}, [el('pre', null, [present(text) ? String(text) : ''])]);
			}
			function join(parts) {
				return parts.filter(function (part) { return present(part[1]); }).map(function (part) { return part[0] + ': ' + part[1]; }).join(';  ');
			}

			var type = data.type || 'Error';
			document.title = 'PHP ' + type + ' - ' + (data.title || '');

			var root = document.getElementById('qcodo-error');
			root.textContent = '';

			// Heading: where it happened, and the environment it happened in
			root.appendChild(el('div', {className: 'heading'}, [
				el('div', {className: 'script'}, [
					el('span', {className: 'small'}, [type + (data.consoleMode ? ' in PHP CLI Script' : ' in PHP Script')]),
					data.script || ''
				]),
				el('div', {className: 'environment'}, [
					join([['PHP Version', environment.phpVersion], ['Zend Engine Version', environment.zendVersion], ['Qcodo Version', environment.qcodoVersion]]),
					el('br'),
					data.consoleMode ?
						join([['Operating System', environment.operatingSystem], ['Working Directory', environment.workingDirectory], ['Run As User', environment.runAsUser]]) :
						join([['Operating System', environment.operatingSystem], ['Application', environment.serverSoftware], ['Server Name', environment.serverName]]),
					data.consoleMode ? null : el('br'),
					data.consoleMode ? null : join([['HTTP User Agent', environment.httpUserAgent]])
				])
			]));

			var page = el('div', {className: 'page'});
			root.appendChild(page);
			// Adds to the page, skipping anything empty (e.g. a field with no value)
			function append(child) { if (child) page.appendChild(child); }

			append(el('div', {className: 'title'}, [
				present(data.additionalMessage) ? data.additionalMessage + '\n' + (data.title || '') : (data.title || '')
			]));
			append(field(type + ' Type', data.objectType));
			append(field('Code', data.code));

			// The request (web only)
			if (!data.consoleMode && (present(data.requestUri) || present(data.clientIp))) {
				append(field('Request', [data.httpMethod, data.requestUri].filter(present).join(' ')));
				append(field('Host', data.httpHost));
				append(field('Client IP', data.clientIp));
				append(field('Request ID', data.requestId));
			}

			if (present(details.renderedPage)) {
				var renderLink = el('a', {href: '#'}, ['Click here']);
				renderLink.onclick = function () {
					// As before: shown in a new window, as HTML (but its scripts are not run)
					var renderWindow = window.open('', '_blank');
					if (renderWindow) renderWindow.document.body.innerHTML = details.renderedPage;
					return false;
				};
				append(el('div', {className: 'field'}, [el('b', null, ['Rendered Page:']), renderLink, ' to view contents able to be rendered']));
			}

			// Source file, with the lines around the error
			append(el('div', {className: 'field'}, [
				el('b', null, ['Source File:']), data.sourceFile || '', '    ', el('b', null, ['Line:']), present(data.sourceLine) ? String(data.sourceLine) : ''
			]));
			var listing = el('pre');
			(details.sourceListing || []).forEach(function (line) {
				var text = (present(line.line) ? 'Line ' + line.line + ':    ' : '') + line.text + '\n';
				listing.appendChild(line.highlight ? el('span', {className: 'highlight'}, [text]) : document.createTextNode(text));
			});
			append(el('div', {className: 'code'}, [listing]));

			// Attributes (e.g. the database error number, and the query)
			(data.attributes || []).forEach(function (attribute) {
				if (attribute.multiLine)
					append(section(attribute.label, code(attribute.contents), false));
				else
					append(field(attribute.label, attribute.contents));
			});

			append(el('div', {className: 'field'}, [el('b', null, ['Call Stack:'])]));
			append(code(data.stackTrace));

			// Every global variable, each collapsible
			var globals = el('div');
			(details.globals || []).forEach(function (variable) {
				globals.appendChild(section(variable.name, code(variable.dump), false));
			});
			append(section('Global Variables Dump', globals, false));

			append(el('div', {className: 'footer'}, [
				type + ' Report Generated:  ' + (data.datetime || data.isoDateTime || ''),
				el('br'),
				present(data.filename) ? type + ' Report Logged:  ' + data.filename : type + ' Report NOT Logged'
			]));
		})();
	</script>
</body>
</html>
<?php unset($__exc_StrTitle); ?>
