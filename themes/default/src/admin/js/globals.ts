/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

/**
 * What the scripts and the templates take from window. It lives in a module of its own because the imports of a
 * module are all evaluated before its body: a script imported after this one finds it there.
 */
import axios from 'axios';
import { csrfToken } from './csrf';

window.axios = axios;

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

/**
 * The CSRF middleware accepts the token either as a csrf_token body field or as this header.
 * Requests with a JSON body have no form field to carry it, so every axios call sends the
 * token from the meta tag of the layout.
 */
axios.defaults.headers.common['X-CSRF-Token'] = csrfToken();
