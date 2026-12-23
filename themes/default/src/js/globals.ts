/**
 * This file is part of JohnCMS Content Management System.
 *
 * @copyright JohnCMS Community
 * @license   https://opensource.org/licenses/GPL-3.0 GPL-3.0
 * @link      https://johncms.com JohnCMS Project
 */

/**
 * What the scripts, the templates and the Vue components take from window. It lives in a module of
 * its own because the imports of a module are all evaluated before its body: a script imported
 * after this one finds it there.
 */
import axios from 'axios';
import { csrfToken } from './csrf';

window.axios = axios;

/**
 * Prism highlights automatically on load, which it does by inspecting
 * document.currentScript. That is null inside an ES module and makes the bundled
 * build throw, so it is switched to manual mode and ./app highlights explicitly.
 */
window.Prism = { manual: true } as unknown as PrismStatic;

axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

/**
 * The CSRF middleware accepts the token either as a csrf_token body field or as this header.
 * Requests with a JSON body have no form field to carry it, so every axios call sends the
 * token from the meta tag of the layout.
 */
axios.defaults.headers.common['X-CSRF-Token'] = csrfToken();
