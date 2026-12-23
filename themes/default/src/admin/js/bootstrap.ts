/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

// Must stay first: the scripts imported after this module read the globals as they load.
import './globals';
import flatpickr from 'flatpickr';
import 'bootstrap';

// The flatpickr locale files are loaded as plain <script> tags and extend window.flatpickr.l10ns.
window.flatpickr = flatpickr;
