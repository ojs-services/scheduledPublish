{**
 * plugins/generic/scheduledPublish/templates/issueFormAssets.tpl
 *
 * Copyright (c) 2026 OJS Services. Distributed under the GNU GPL v3; see LICENSE.
 * Styles and behaviour of the scheduling fields (issueFormFields.tpl): the place next to
 * volume, number and year, OJS's own calendar (jQuery UI datepicker) and the time list.
 * The same file serves the OJS 3.3 and the OJS 3.4-3.5 package.
 *}
{literal}
<style>
	.pkp_form .scheduledPublishFields { width: 25%; min-width: 11.5rem; padding-right: 0; }
	.pkp_form .scheduledPublishFields.scheduledPublishWrapped { margin-top: 0.75rem; }
	.pkp_form .scheduledPublishInputs { display: flex; gap: 0.375rem; }
	.pkp_form .scheduledPublishInputs input.field { flex: 1 1 0; width: auto; min-width: 0; }
	.pkp_form .scheduledPublishInputs select.field { flex: 0 0 5.25rem; width: 5.25rem; }
	.pkp_form .scheduledPublishLabels { display: flex; justify-content: space-between; align-items: baseline; gap: 0.5rem; }
	.pkp_form .scheduledPublishClear { margin: 0; padding: 0; border: 0; background: none; font: inherit; font-size: 0.75rem; line-height: 1.5; color: #006798; text-decoration: underline; cursor: pointer; }
	.pkp_form .scheduledPublishClear:hover, .pkp_form .scheduledPublishClear:focus { color: #008acb; }
	.pkp_form .scheduledPublishClear[hidden] { display: none; }
	.pkp_form .scheduledPublishInfo { clear: both; padding-top: 0.75rem; }
	.pkp_form .scheduledPublishInfo .description, .pkp_form .scheduledPublishInfo .scheduledPublishStatus { margin: 0 0 0.5rem 0; }
	.pkp_form .scheduledPublishInfo .description + .description { margin-top: 0; }
	.pkp_form .scheduledPublishInfo .pkp_notification { margin-bottom: 0.5rem; }
	.pkp_form .scheduledPublishInfo .scheduledPublishError { display: block; margin: 0 0 0.5rem 0; }
	.pkp_form .scheduledPublishDetails summary { display: inline-block; font-size: 0.75rem; line-height: 1.5; color: #006798; cursor: pointer; }
	.pkp_form .scheduledPublishDetails summary::before { content: "\25B8\00A0"; }
	.pkp_form .scheduledPublishDetails[open] summary::before { content: "\25BE\00A0"; }
	.pkp_form .scheduledPublishDetails summary::-webkit-details-marker { display: none; }
	.pkp_form .scheduledPublishDetails[open] summary { margin-bottom: 0.5rem; }
	.pkp_form .scheduledPublishDetails .description:last-child { margin-bottom: 0; }
	.pkp_form #scheduledPublishArea .scheduledPublishFields { float: none; width: 16rem; max-width: 100%; padding-right: 0; }
</style>
<script>
(function ($) {
	var $fields = $('#scheduledPublishFields');
	if (!$fields.length || $fields.data('scheduledPublishReady')) {
		return;
	}
	$fields.data('scheduledPublishReady', true);

	var $form = $fields.closest('form'),
		$info = $form.find('#scheduledPublishInfo'),
		$date = $fields.find('#scheduledPublishDate'),
		$value = $fields.find('#scheduledPublishDateValue'),
		$time = $fields.find('#scheduledPublishTime'),
		$clear = $fields.find('#scheduledPublishClear'),
		locked = $fields.attr('data-locked') === '1',
		origDate = $fields.attr('data-orig-date') || '',
		origTime = $fields.attr('data-orig-time') || '',
		shownDate = $value.val() || '',
		hasPicker = !!($.datepicker && $.fn.datepicker),
		format = $date.attr('data-date-format') || 'yy-mm-dd',
		lastSlot = '23:30',
		escapeForCalendar = false;

	// Up, next to volume, number and year; the row wraps where there is no room.
	var $year = $form.find('#identificationArea input[name="year"]'),
		$row = $year.length ? $year.closest('.section') : $form.find('#identificationArea').children('.section').first();
	if ($row.length) {
		$row.append($fields).append($info);
		$form.find('#scheduledPublishArea').remove();
		// Where the fields wrapped under the row they get some air above them.
		var spaceOut = function () {
			if (!$.contains(document.documentElement, $fields[0])) {
				$(window).off('resize', spaceOut);
				return;
			}
			$fields.toggleClass('scheduledPublishWrapped', $fields.position().top > $year.closest('.inline').position().top + 1);
		};
		if ($year.length) {
			$(window).on('resize', spaceOut);
			spaceOut();
		}
	}

	function pad(n) {
		return (n < 10 ? '0' : '') + n;
	}

	// The clock of OJS, not of the browser: the server's wall time when the form was drawn, kept running.
	var stamp = /^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d):(\d\d)$/.exec($fields.attr('data-now') || ''),
		drawn = Date.now(),
		base = stamp ? Date.UTC(+stamp[1], stamp[2] - 1, +stamp[3], +stamp[4], +stamp[5], +stamp[6]) : Date.UTC(1970, 0, 1) - new Date().getTimezoneOffset() * 60000 + drawn;
	function clock() {
		var d = new Date(base + (Date.now() - drawn));
		return {
			date: d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()),
			time: pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes())
		};
	}
	function parseIso(text) {
		var p = /^(\d{4})-(\d\d)-(\d\d)$/.exec(text || '');
		return p ? new Date(+p[1], p[2] - 1, +p[3]) : null;
	}
	function iso(d) {
		return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
	}
	// The earliest day that can be chosen: today, tomorrow once today's last time has passed;
	// never later than the day already stored or shown, so drawing the form changes nothing.
	function minDay() {
		var now = clock(), min = now.date, next;
		if (now.time >= lastSlot) {
			next = parseIso(now.date);
			next.setDate(next.getDate() + 1);
			min = iso(next);
		}
		if (origDate && origDate < min) {
			min = origDate;
		}
		if (shownDate && shownDate < min) {
			min = shownDate;
		}
		return min;
	}

	// Month and day names of the interface language, from the browser; English is jQuery UI's own.
	function names(tag) {
		var out = {}, long, short, dayLong, dayShort, i, d;
		try {
			tag = String(tag || '').replace(/@.*$/, '').replace(/_/g, '-');
			if (!tag || /^en(-|$)/i.test(tag) || !window.Intl || !Intl.DateTimeFormat.supportedLocalesOf(tag).length) {
				return out;
			}
			long = new Intl.DateTimeFormat(tag, {month: 'long', timeZone: 'UTC'});
			short = new Intl.DateTimeFormat(tag, {month: 'short', timeZone: 'UTC'});
			dayLong = new Intl.DateTimeFormat(tag, {weekday: 'long', timeZone: 'UTC'});
			dayShort = new Intl.DateTimeFormat(tag, {weekday: 'short', timeZone: 'UTC'});
			out = {monthNames: [], monthNamesShort: [], dayNames: [], dayNamesShort: [], dayNamesMin: [], firstDay: 1};
			for (i = 0; i < 12; i++) {
				d = new Date(Date.UTC(2021, i, 15));
				out.monthNames.push(long.format(d));
				out.monthNamesShort.push(short.format(d));
			}
			for (i = 0; i < 7; i++) {
				d = new Date(Date.UTC(2021, 7, 1 + i)); // 1 August 2021 was a Sunday
				out.dayNames.push(dayLong.format(d));
				out.dayNamesShort.push(dayShort.format(d));
				out.dayNamesMin.push(dayShort.format(d).replace(/\.$/, '').slice(0, 3));
			}
		} catch (e) {
			return {};
		}
		return out;
	}
	var regional = names($fields.attr('data-locale'));

	// The field the editor sees holds the journal's date format; the hidden one is sent, as YYYY-MM-DD.
	function show(day) {
		var d = parseIso(day);
		$value.val(d ? day : '');
		$date.val(d ? (hasPicker ? $.datepicker.formatDate(format, d, regional) : day) : '');
	}
	// What the visible field holds: 'YYYY-MM-DD', '' when empty, null when it is not a date.
	function read() {
		var text = $.trim($date.val());
		if (text === '') {
			return '';
		}
		if (!hasPicker) {
			return parseIso(text) ? text : null;
		}
		try {
			return iso($.datepicker.parseDate(format, text, regional));
		} catch (e) {
			return null;
		}
	}

	show(shownDate);
	if (locked) {
		return; // a task is publishing the issue: the stored values are shown and sent back as they are
	}

	// Times that have passed cannot be chosen; the stored time of the stored day always can.
	function refresh() {
		var day = $value.val(), now = clock(), $options = $time.find('option'), $chosen, $free, $nine;
		$clear.prop('hidden', !day);
		if (!day) {
			$options.prop('disabled', false).first().prop('hidden', false);
			$time.val('').prop('disabled', true);
			return;
		}
		$time.prop('disabled', false);
		$options.each(function () {
			if (this.value === '') {
				this.disabled = true;
				this.hidden = true;
			} else {
				this.disabled = !(day === origDate && this.value === origTime) &&
						(day < now.date || (day === now.date && this.value <= now.time));
			}
		});
		$chosen = $options.filter(':selected');
		if (!$chosen.length || $chosen.val() === '' || $chosen.prop('disabled')) {
			$free = $options.filter(function () {
				return !this.disabled && /:(00|30)$/.test(this.value);
			});
			$nine = $free.filter('[value="09:00"]');
			$time.val(($nine.length ? $nine : $free.first()).val() || '');
		}
	}

	// On a narrow window jQuery UI lets the calendar run past the right edge; pull it back in.
	function keepInWindow() {
		var calendar = document.getElementById('ui-datepicker-div'), box, over;
		if (!calendar || !$.datepicker._datepickerShowing) {
			return;
		}
		box = calendar.getBoundingClientRect();
		over = box.right - document.documentElement.clientWidth;
		if (over > 0) {
			calendar.style.left = Math.max(parseFloat(calendar.style.left) - box.left, parseFloat(calendar.style.left) - over) + 'px';
		}
	}

	if (hasPicker) {
		// Escape closes the calendar; the same key press must not go on to close the whole form.
		// Bound before the calendar, so it sees whether the calendar was open.
		$date.on('keydown keyup', function (event) {
			if (event.key !== 'Escape') {
				return;
			}
			if (event.type === 'keydown') {
				escapeForCalendar = $.datepicker._datepickerShowing === true;
			}
			if (escapeForCalendar) {
				event.stopPropagation();
			}
		});
		$date.datepicker($.extend({}, regional, {
			dateFormat: format,
			minDate: parseIso(minDay()),
			beforeShow: function () {
				window.setTimeout(keepInWindow, 0);
				return {minDate: parseIso(minDay())};
			},
			// The day comes from the calendar itself, not from reading the text back.
			onSelect: function (text, picked) {
				show(picked.selectedYear + '-' + pad(picked.selectedMonth + 1) + '-' + pad(picked.selectedDay));
				refresh();
			}
		}));
	} else {
		$date.attr({type: 'date', min: minDay()});
	}

	$date.on('change', function () {
		var day = read(), min = minDay();
		if (day === null) {
			day = $value.val(); // not a date: back to the last valid day
		} else if (day !== '' && day < min) {
			day = min;
		}
		show(day);
		refresh();
	});
	// While a date is being typed: as soon as it is a day that can be chosen, the time list
	// opens up, so the Tab key finds it. The text itself is tidied when the field is left.
	$date.on('input', function () {
		var day = read();
		if (day === '' || (day && day >= minDay())) {
			$value.val(day);
			refresh();
		}
	});
	$time.on('focus mousedown keydown', refresh);
	$clear.on('click', function () {
		$date.val('').trigger('change');
	});
	refresh();
}(jQuery));
</script>
{/literal}
