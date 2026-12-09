import { createRelationPicker, type RelationOption } from './relation-picker';
import { initializeAdminEditors, removeAdminEditors, setAdminEditorValue } from './editor';
import { required } from './dom';

type Field = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement | HTMLButtonElement;

/** What a type's default was before switching to another kind of value. */
interface DefaultDraft {
  value: string;
  values: string[];
  use: boolean;
}

const isField = (element: Element): element is Field => element instanceof HTMLInputElement || element instanceof HTMLSelectElement
  || element instanceof HTMLTextAreaElement || element instanceof HTMLButtonElement;

const isOption = (option: unknown): option is RelationOption => typeof option === 'object' && option !== null
  && typeof (option as Record<string, unknown>).code === 'string' && typeof (option as Record<string, unknown>).label === 'string';

/** Strings, texts and HTML share their default: switching between them keeps it. */
const defaultGroup = (value: string) => (['string', 'text', 'html'].includes(value) ? 'text' : value);

/** Shows a group of settings, and takes its fields out of the form while it is hidden. */
const toggle = (group: HTMLElement, visible: boolean) => {
  group.hidden = !visible;
  if (group instanceof HTMLFieldSetElement) group.disabled = !visible;
};

/** The settings of a field: which inputs fit its type, and its default value in the shape it has. */
document.querySelectorAll('[data-collection-field-settings]').forEach(form => {
  if (form instanceof HTMLFormElement) setUpForm(form);
});

/** The fields named by the errors of the server are marked invalid, and described by their message. */
function markErrors(form: HTMLFormElement): void {
  const fieldErrors: Record<string, string> = JSON.parse(form.dataset.fieldErrors ?? '{}');
  const fields = [...form.querySelectorAll('[name]')].filter(isField);
  for (const key of Object.keys(fieldErrors)) {
    const [name, index] = key.split('.');
    const inputs = fields.filter(input => input.type !== 'hidden' && input.name === (index === undefined ? name : `${name}[]`));
    for (const input of index === undefined ? inputs : inputs.slice(Number(index), Number(index) + 1)) {
      input.setAttribute('aria-invalid', 'true');
      input.setAttribute('aria-describedby', [input.getAttribute('aria-describedby'), `error-${key.replaceAll('.', '-')}`].filter(Boolean).join(' '));
      input.classList.add('is-invalid');
    }
  }
}

/** A group of file types: its switch chooses them all, and shows when only some are chosen. */
function setUpFileTypes(group: Element): () => void {
  const toggler = required(group, '[data-file-type-toggle]', HTMLInputElement);
  const types = [...group.querySelectorAll<HTMLInputElement>('input[name="allowed_mime_types[]"]')];
  const sync = () => {
    const chosen = types.filter(input => input.checked).length;
    toggler.checked = chosen === types.length;
    toggler.indeterminate = chosen > 0 && chosen < types.length;
  };
  toggler.hidden = false;
  toggler.addEventListener('change', () => types.forEach(input => { input.checked = toggler.checked; }));
  types.forEach(input => input.addEventListener('change', sync));
  sync();
  return sync;
}

function setUpForm(form: HTMLFormElement): void {
  const multiple = required(form, 'input[name="multiple"]', HTMLInputElement);
  const type = required(form, 'select[name="type"]', HTMLSelectElement);
  const useDefault = required(form, 'input[name="use_default"]', HTMLInputElement);
  const defaults = required(form, '[data-default-settings]', HTMLElement);
  const dateSettings = required(form, '[data-date-default-settings]', HTMLElement);
  const dateMode = required(form, 'select[name="date_default_mode"]', HTMLSelectElement);
  const requiredSwitch = required(form, 'input[name="required"]', HTMLInputElement);
  const deletion = required(form, 'select[name="relation_on_delete"]', HTMLSelectElement);
  const role = required(form, 'select[name="role"]', HTMLSelectElement);
  const maxValues = required(form, 'input[name="max_values"]', HTMLInputElement);
  const maxLength = required(form, 'input[name="max_length"]', HTMLInputElement);
  const repeat = required(defaults, '[data-collection-repeat]', HTMLElement);
  const repeatRows = required(repeat, '[data-repeat-rows]', HTMLElement);
  const addDefault = required(repeat, 'button[data-repeat-op="add"]', HTMLButtonElement);
  const lookup = required(form, '[data-default-lookup]', HTMLElement);
  const lookupStatus = required(lookup, '[data-relation-status]', HTMLElement);
  const lookupError = lookup.dataset.error ?? '';
  const choice = required(form, '[data-default-choice]', HTMLElement);
  const choiceSelect = required(choice, 'select', HTMLSelectElement);
  const single = required(form, 'textarea[name="default_value"]', HTMLTextAreaElement);
  const singleGroup = required(form, '[data-default-single]', HTMLElement);
  const multipleGroup = required(form, '[data-default-multiple]', HTMLElement);
  const target = required(form, 'select[name="target_collection_id"]', HTMLSelectElement);
  const sizeUnit = required(form, 'select[name="file_size_unit"]', HTMLSelectElement);
  const isDate = () => ['date', 'datetime'].includes(type.value);
  const defaultDrafts = new Map<string, DefaultDraft>();
  let shownGroup = defaultGroup(type.value);
  let lookupOptions: RelationOption[] = JSON.parse(lookup.dataset.options ?? '[]');
  let lookupRequest: AbortController | null = null;
  let htmlQueue: Promise<unknown> = Promise.resolve();

  markErrors(form);

  const repeatedSources = () => [...defaults.querySelectorAll<HTMLTextAreaElement>('[data-default-multiple] [data-repeat-row] textarea')];
  const selectedDefaults = () => (multiple.checked ? repeatedSources().map(source => source.value) : [single.value]).filter(value => value.trim() !== '');
  const editorOf = (source: Element) => source.closest<HTMLElement>('[data-default-html]');
  const limitOf = () => Number(repeat.dataset.limit);

  /** An HTML default is edited in an editor; another type takes the bare textarea back. */
  const syncHtml = () => {
    htmlQueue = htmlQueue.then(async () => {
      for (const source of defaults.querySelectorAll('textarea')) {
        const wrapper = editorOf(source);
        if (source.matches(':disabled') && !wrapper) continue;
        if (type.value === 'html' && !wrapper) {
          const template = required(form.parentElement ?? document, 'template[data-default-editor-template]', HTMLTemplateElement);
          const editor = template.content.firstElementChild?.cloneNode(true);
          if (!(editor instanceof HTMLElement)) throw new Error('The template of the default editor is empty.');
          editor.setAttribute('data-default-html', '');
          editor.querySelector('label')?.remove();
          const placeholder = required(editor, 'textarea', HTMLTextAreaElement);
          source.setAttribute('aria-label', form.querySelector(`label[for="${source.id}"]`)?.textContent?.trim() || placeholder.getAttribute('aria-label') || '');
          source.before(editor);
          placeholder.replaceWith(source);
          source.hidden = false;
          await initializeAdminEditors(editor);
        } else if (type.value !== 'html' && wrapper) {
          if (!await removeAdminEditors(wrapper)) continue;
          wrapper.replaceWith(source);
        }
      }
      enhanceDefaults();
    }).catch(error => { console.error('Could not update default editors.', error); });
  };

  /** The default rows follow the number of values; a fixed default above it is invalid. */
  const updateLimit = () => {
    const limit = /^\d+$/.test(maxValues.value) && Number(maxValues.value) >= 1 && Number(maxValues.value) <= 1000 ? Number(maxValues.value) : 1000;
    repeat.dataset.limit = String(limit);
    const sources = [...repeat.querySelectorAll<HTMLTextAreaElement>('[data-repeat-row] textarea')];
    addDefault.disabled = sources.length >= limit;
    const fixed = useDefault.checked && (!isDate() || dateMode.value === 'fixed') && multiple.checked;
    maxValues.setCustomValidity(fixed && sources.filter(source => source.value.trim() !== '').length > limit ? defaults.dataset.limitError ?? '' : '');
  };

  /** The select of a default chosen from the options of the field, or from yes and no. */
  const choiceControl = (source: HTMLTextAreaElement): HTMLSelectElement | null => {
    const control = document.createElement('select');
    control.className = 'form-select';
    if (type.value === 'select') {
      control.add(new Option(defaults.dataset.empty, ''));
      form.querySelectorAll('[data-key="options"] [data-repeat-row]').forEach(row => {
        const code = required(row, '[name="option_code[]"]', HTMLInputElement).value;
        const label = required(row, '[name="option_label[]"]', HTMLInputElement).value;
        const active = required(row, '[name="option_active[]"]', HTMLSelectElement).value === '1';
        if (code && active) control.add(new Option(label || code, code));
      });
      if (source.value && ![...control.options].some(option => option.value === source.value)) {
        const unavailable = new Option(source.value, source.value);
        unavailable.disabled = true;
        control.add(unavailable);
        control.setCustomValidity(defaults.dataset.invalid ?? '');
        control.setAttribute('aria-invalid', 'true');
      }
      return control;
    }
    for (const [value, label] of [['', defaults.dataset.empty], ['1', defaults.dataset.yes], ['0', defaults.dataset.no]]) {
      control.add(new Option(label, value));
    }
    return ['', '0', '1'].includes(source.value) ? control : null;
  };

  /** The input of a default typed in, bounded as the field is. */
  const inputControl = (inputType: string): HTMLInputElement => {
    const control = document.createElement('input');
    control.className = 'form-control';
    control.type = inputType;
    if (inputType === 'number') control.step = type.value === 'integer' ? '1' : 'any';
    if (inputType === 'datetime-local') control.step = '1';
    if (inputType === 'number') {
      for (const bound of ['min', 'max']) {
        const value = required(form, `[name="${bound}_value"]`, HTMLInputElement).value;
        if (value !== '') control.setAttribute(bound, value);
      }
    }
    if (inputType === 'text') {
      for (const bound of ['min', 'max']) {
        const value = required(form, `[name="${bound}_length"]`, HTMLInputElement).value;
        if (/^\d+$/.test(value)) control.setAttribute(`${bound}length`, value);
      }
    }
    return control;
  };

  /** A default typed as text gets the native control of its type, which writes into the textarea. */
  const enhanceSource = (source: HTMLTextAreaElement) => {
    if (editorOf(source)) return;
    const existing = source.previousElementSibling;
    if (existing?.hasAttribute('data-default-control')) existing.remove();
    source.hidden = false;
    const label = form.querySelector<HTMLLabelElement>(`label[for="${source.id}"], label[for="${source.id}-control"]`);
    if (label) label.htmlFor = source.id;
    if (type.value === 'relation') { source.hidden = true; return; }
    const inputType = ({string: 'text', integer: 'number', double: 'number', date: 'date', datetime: 'datetime-local'} as Record<string, string>)[type.value];
    const choosing = ['boolean', 'select'].includes(type.value);
    if (!inputType && !choosing) return;
    if (type.value === 'string' && /[\r\n]/.test(source.value)) return;
    const control = choosing ? choiceControl(source) : inputControl(inputType);
    if (!control) return;
    control.setAttribute('data-default-control', '');
    const value = type.value === 'datetime' ? source.value.replace(' ', 'T')
      : type.value === 'date' && /^\d{4}-\d{2}-\d{2} 00:00:00$/.test(source.value) ? source.value.slice(0, 10) : source.value;
    control.value = value;
    // Native controls may sanitize invalid input. Keep the original editable in that case.
    if (value !== '' && control.value === '') return;
    control.id = `${source.id}-control`;
    for (const attribute of ['aria-invalid', 'aria-describedby']) {
      const copied = source.getAttribute(attribute);
      if (copied !== null) control.setAttribute(attribute, copied);
    }
    if (source.classList.contains('is-invalid')) control.classList.add('is-invalid');
    if (label) label.htmlFor = control.id;
    control.addEventListener('input', () => {
      source.value = control.value;
      control.setCustomValidity('');
      control.removeAttribute('aria-invalid');
    });
    source.before(control);
    source.hidden = true;
  };

  const enhanceDefaults = () => {
    updateLimit();
    defaults.querySelectorAll('textarea').forEach(enhanceSource);
    relationPicker.refresh();
    const rawInputVisible = [...defaults.querySelectorAll('textarea')].some(source => !source.hidden && !source.matches(':disabled'));
    defaults.querySelectorAll<HTMLElement>('[data-default-raw-help]').forEach(hint => {
      hint.hidden = hint.dataset.defaultHelpTypes !== type.value || !rawInputVisible;
    });
  };

  /** Only the roles that fit the type and the number of values are offered. */
  const updateRole = () => {
    let available = 0;
    for (const option of [...role.options].filter(candidate => candidate.dataset.types)) {
      const fits = (option.dataset.types ?? '').split(' ').includes(type.value) && (!('multiple' in option.dataset) || multiple.checked);
      option.hidden = !fits;
      option.disabled = !fits;
      if (fits) available++;
      else if (option.selected) role.value = '';
    }
    required(form, '[data-field-role]', HTMLElement).hidden = available === 0 && role.value === '';
  };

  const updateRelation = () => {
    const requiredRelation = requiredSwitch.checked && type.value === 'relation';
    required(deletion, 'option[value="clear"]', HTMLOptionElement).disabled = requiredRelation;
    if (requiredRelation) deletion.value = 'restrict';
    required(form, '[data-required-relation-help]', HTMLElement).hidden = !requiredRelation;
    form.querySelectorAll<HTMLElement>('[data-relation-delete-help]').forEach(help => { help.hidden = requiredRelation || help.dataset.relationDeleteHelp !== deletion.value; });
  };

  const update = () => {
    const date = isDate();
    toggle(dateSettings, date);
    required(form, '[data-default-toggle]', HTMLElement).hidden = date || type.value === 'relation';
    if (type.value === 'relation') useDefault.checked = (multiple.checked ? repeatedSources() : [single]).some(source => source.value.trim() !== '');
    if (date) useDefault.checked = dateMode.value !== 'none';
    if (type.value === 'file') useDefault.checked = false;
    defaults.hidden = type.value === 'file';
    const current = required(dateMode, 'option[value="current"]', HTMLOptionElement);
    current.textContent = (type.value === 'date' ? current.dataset.currentDateLabel : current.dataset.currentDatetimeLabel) ?? '';
    required(form, '[data-date-current-help]', HTMLElement).hidden = !date || dateMode.value !== 'current';
    const fixedDefault = useDefault.checked && (!date || dateMode.value === 'fixed');
    if (date && !fixedDefault) toggle(choice, false);
    updateRelation();
    const boolean = type.value === 'boolean';
    if (boolean) requiredSwitch.checked = false;
    required(form, '[data-field-required]', HTMLElement).hidden = boolean;
    required(form, '[data-field-multiple-switch]', HTMLElement).hidden = boolean && !multiple.checked;
    updateRole();
    maxLength.max = type.value === 'string' ? '255' : '1000000';
    toggle(lookup, type.value === 'relation');
    toggle(singleGroup, fixedDefault && !multiple.checked);
    toggle(multipleGroup, fixedDefault && multiple.checked);
    if (type.value === 'relation') {
      singleGroup.hidden = true;
      multipleGroup.hidden = true;
    }
    form.querySelectorAll<HTMLElement>('[data-field-types]').forEach(group => toggle(group, (group.dataset.fieldTypes ?? '').split(' ').includes(type.value)));
    form.querySelectorAll<HTMLElement>('[data-field-multiple]').forEach(group => toggle(group, multiple.checked));
    form.querySelectorAll<HTMLInputElement>('input[name="min_value"], input[name="max_value"]').forEach(input => {
      input.step = type.value === 'integer' ? '1' : 'any';
    });
    enhanceDefaults();
    syncHtml();
  };

  /** Writes a value into the single default, through its editor when it has one. */
  const writeSingle = (value: string) => {
    const wrapper = editorOf(single);
    if (wrapper) setAdminEditorValue(wrapper, value);
    else single.value = value;
  };

  /** Makes the default rows hold the values: one empty row at least; false when a row refused to go. */
  const writeRepeated = async (values: string[]) => {
    toggle(multipleGroup, true);
    const rows = () => [...repeatRows.children];
    const count = Math.max(1, values.length);
    for (const row of rows().slice(count)) {
      if (!await removeAdminEditors(row)) return false;
      row.remove();
    }
    while (rows().length < count) {
      const before = rows().length;
      addDefault.click();
      if (rows().length === before) return false;
    }
    repeatedSources().forEach((source, index) => {
      const wrapper = editorOf(source);
      if (wrapper) setAdminEditorValue(wrapper, values[index] ?? '');
      else source.value = values[index] ?? '';
    });
    repeat.dispatchEvent(new Event('collection:refresh'));
    required(repeat, '[data-repeat-status]', HTMLElement).textContent = '';
    return true;
  };

  const cancelLookup = () => {
    lookupRequest?.abort();
    lookupRequest = null;
    lookup.removeAttribute('aria-busy');
  };

  const relationPicker = createRelationPicker({
    form,
    lookup: required(lookup, '[data-relation-picker]', HTMLElement),
    isActive: () => type.value === 'relation',
    isMultiple: () => multiple.checked,
    getTarget: () => ({value: target.value, label: target.selectedOptions[0]?.textContent ?? ''}),
    getOptions: () => lookupOptions,
    search: term => loadLookup(term),
    getLimit: limitOf,
    cancelSearch: cancelLookup,
    getValues: selectedDefaults,
    setValues: async values => {
      const chosenTarget = target.value;
      const shape = multiple.checked;
      await htmlQueue;
      if (type.value !== 'relation' || chosenTarget !== target.value || shape !== multiple.checked) return false;
      if (multiple.checked) {
        if (values.length > limitOf()) {
          lookupStatus.textContent = defaults.dataset.limitError ?? '';
          return false;
        }
        if (!await writeRepeated(values)) return false;
      } else single.value = values[0] ?? '';
      useDefault.checked = values.length > 0;
      update();
      return true;
    },
  });

  /** The records of the target that match the term, or null when the search failed or was superseded. */
  const loadLookup = async (term?: string): Promise<RelationOption[] | null> => {
    lookupRequest?.abort();
    const request = new AbortController();
    lookupRequest = request;
    lookup.setAttribute('aria-busy', 'true');
    try {
      const body = new FormData(form);
      if (term !== undefined) body.set('default_query', term);
      const response = await fetch(lookup.dataset.url ?? '', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        body,
        signal: request.signal,
      });
      const data: unknown = await response.json();
      const answer = (typeof data === 'object' && data !== null ? data : {}) as {error?: unknown, options?: unknown};
      if (!response.ok) throw new Error(typeof answer.error === 'string' ? answer.error : lookupError);
      if (!Array.isArray(answer.options) || !answer.options.every(isOption)) throw new Error(lookupError);
      if (lookupRequest !== request) return null;
      lookupOptions = answer.options;
      lookupStatus.textContent = '';
      enhanceDefaults();
      return lookupOptions;
    } catch (error) {
      const aborted = error instanceof DOMException && error.name === 'AbortError';
      if (lookupRequest === request && !aborted) {
        lookupStatus.textContent = error instanceof TypeError ? lookupError : ((error instanceof Error && error.message) || lookupError);
      }
      return null;
    } finally {
      if (lookupRequest === request) lookup.removeAttribute('aria-busy');
    }
  };

  const invalidateLookup = () => {
    cancelLookup();
    lookupOptions = [];
    lookupStatus.textContent = '';
    enhanceDefaults();
  };

  /** The names of the chosen records are loaded again for a target that changed. */
  const reloadSelected = () => {
    if (type.value === 'relation' && target.value && selectedDefaults().length) void loadLookup('');
  };

  /** A default belongs to its kind of value: another kind starts empty, and coming back restores it. */
  const switchDefaults = () => {
    const group = defaultGroup(type.value);
    if (group === shownGroup) return;
    defaultDrafts.set(shownGroup, {value: single.value, values: repeatedSources().map(source => source.value), use: useDefault.checked});
    shownGroup = group;
    const draft = defaultDrafts.get(group) ?? {value: '', values: [], use: false};
    toggle(choice, false);
    useDefault.checked = draft.use;
    writeSingle(draft.value);
    htmlQueue = htmlQueue.then(() => writeRepeated(draft.values)).catch(error => { console.error('Could not restore default values.', error); }).then(() => {
      update();
      reloadSelected();
    });
  };

  /** Leaving several values for one asks which of them to keep. */
  const switchMultiple = () => {
    if (isDate() && dateMode.value !== 'fixed') {
      toggle(choice, false);
      update();
      return;
    }
    if (multiple.checked) {
      toggle(multipleGroup, true);
      if (single.value !== '' && repeatedSources().every(source => source.value === '')) {
        if (!repeatedSources().length) addDefault.click();
        const first = repeatedSources()[0];
        if (first) {
          first.value = single.value;
          const wrapper = editorOf(first);
          if (wrapper) setAdminEditorValue(wrapper, single.value);
        }
      }
    } else {
      const values = repeatedSources().map(source => source.value).filter(value => value.trim() !== '');
      if (values.length > 1) {
        multiple.checked = true;
        choiceSelect.replaceChildren(...values.map((value, index) => new Option(`${index + 1}. ${type.value === 'relation' ? relationPicker.label(value) : value}`, value)));
        toggle(choice, true);
        choiceSelect.focus();
        return;
      }
      single.value = values[0] ?? single.value;
      const wrapper = editorOf(single);
      if (wrapper) setAdminEditorValue(wrapper, single.value);
    }
    toggle(choice, false);
    update();
  };

  const fileTypeGroups = [...form.querySelectorAll('[data-file-type-group]')].map(setUpFileTypes);
  let currentSizeUnit = Number(sizeUnit.value);
  sizeUnit.addEventListener('change', () => {
    const size = required(form, 'input[name="max_file_bytes"]', HTMLInputElement);
    const unit = Number(sizeUnit.value);
    if (size.value !== '' && Number.isFinite(Number(size.value))) size.value = String(Number(size.value) * currentSizeUnit / unit);
    currentSizeUnit = unit;
  });

  target.addEventListener('change', () => {
    invalidateLookup();
    reloadSelected();
  });
  type.addEventListener('change', invalidateLookup);
  multiple.addEventListener('change', switchMultiple);
  required(choice, '[data-default-choose]', HTMLElement).addEventListener('click', event => {
    event.preventDefault();
    writeSingle(choiceSelect.value);
    multiple.checked = false;
    toggle(choice, false);
    update();
    const control = single.previousElementSibling;
    if (control instanceof HTMLElement && control.matches('[data-default-control]')) control.focus();
    else single.focus();
  });
  required(choice, '[data-default-cancel]', HTMLElement).addEventListener('click', event => {
    event.preventDefault();
    toggle(choice, false);
    multiple.focus();
  });
  type.addEventListener('change', switchDefaults);
  type.addEventListener('change', update);
  requiredSwitch.addEventListener('change', update);
  deletion.addEventListener('change', update);
  useDefault.addEventListener('change', update);
  dateMode.addEventListener('change', update);
  maxValues.addEventListener('input', updateLimit);
  defaults.addEventListener('input', updateLimit);
  for (const input of form.querySelectorAll('[name="min_length"], [name="max_length"], [name="min_value"], [name="max_value"]')) input.addEventListener('change', enhanceDefaults);
  form.addEventListener('collection:values-changed', event => {
    if (!(event.target instanceof Element)) return;
    if (defaults.contains(event.target) || event.target.matches('[data-key="options"]')) {
      enhanceDefaults();
      syncHtml();
    }
  });
  const optionsEdited = (event: Event) => {
    if (event.target instanceof Element && event.target.closest('[data-key="options"]')) enhanceDefaults();
  };
  form.addEventListener('input', optionsEdited);
  form.addEventListener('change', optionsEdited);
  form.addEventListener('reset', () => queueMicrotask(() => {
    cancelLookup();
    toggle(choice, false);
    lookupOptions = JSON.parse(lookup.dataset.options ?? '[]');
    currentSizeUnit = Number(sizeUnit.value);
    fileTypeGroups.forEach(sync => sync());
    shownGroup = defaultGroup(type.value);
    defaultDrafts.clear();
    update();
  }));
  form.addEventListener('submit', () => {
    required(form, 'input[name="default_type"]', HTMLInputElement).value = type.value;
  });
  update();
  form.parentElement?.querySelector<HTMLElement>('[data-field-error-summary]')?.focus();
}
