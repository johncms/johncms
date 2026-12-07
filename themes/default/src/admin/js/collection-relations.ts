import { createRelationPicker, type RelationOption } from './relation-picker';
import { required } from './dom';

const isOption = (option: unknown): option is RelationOption => typeof option === 'object' && option !== null
  && typeof (option as Record<string, unknown>).code === 'string' && typeof (option as Record<string, unknown>).label === 'string';

/**
 * A relation field of an item: the search of components/relation-picker.twig over the target
 * collection, with the chosen records kept as hidden fields named after the field.
 */
document.querySelectorAll<HTMLElement>('[data-collection-relation]').forEach(root => {
  const form = root.closest('form');
  if (form) setUpField(root, form);
});

function setUpField(root: HTMLElement, form: HTMLFormElement): void {
  const values = required(root, '[data-relation-values]', HTMLElement);
  const status = required(root, '[data-relation-status]', HTMLElement);
  const multiple = root.dataset.multiple === '1';
  const limit = Number(root.dataset.limit);
  const name = root.dataset.name ?? '';
  const error = root.dataset.error ?? '';
  let options: RelationOption[] = JSON.parse(root.dataset.options ?? '[]');
  let pending: AbortController | null = null;

  const getValues = () => [...values.querySelectorAll('input')].map(input => input.value).filter(value => value !== '');
  const write = (list: string[]) => {
    const inputs = (multiple ? list : [list[0] ?? '']).map(value => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = multiple ? `${name}[]` : name;
      input.value = value;
      return input;
    });
    values.replaceChildren(...inputs);
  };

  const picker = createRelationPicker({
    form,
    lookup: required(root, '[data-relation-picker]', HTMLElement),
    isActive: () => true,
    isMultiple: () => multiple,
    // Without access to the target the search stays disabled and says why.
    getTarget: () => (root.dataset.available === '1' ? {value: '1', label: root.dataset.target ?? ''} : {value: '', label: ''}),
    getLimit: () => limit,
    getOptions: () => options,
    getValues,
    setValues: async list => {
      if (multiple && list.length > limit) {
        status.textContent = root.dataset.limitError ?? '';
        return false;
      }
      write(list);
      return true;
    },
    search: async term => {
      pending?.abort();
      const request = new AbortController();
      pending = request;
      try {
        const url = new URL(root.dataset.source ?? '', window.location.origin);
        url.searchParams.set('q', term);
        const response = await fetch(url, {signal: request.signal, headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
        const data = await response.json();
        const found: unknown = data.options;
        if (!response.ok || !Array.isArray(found) || !found.every(isOption)) {
          throw new Error(error);
        }
        if (pending !== request) return null;
        // The chosen records keep their names even when the search no longer finds them.
        const known = new Map(options.map(option => [option.code, option]));
        found.forEach(option => known.set(option.code, option));
        options = getValues().map(code => known.get(code)).filter((option): option is RelationOption => option !== undefined);
        found.forEach(option => { if (!options.includes(option)) options.push(option); });
        return found;
      } catch (failure) {
        if (!(failure instanceof DOMException && failure.name === 'AbortError') && pending === request) status.textContent = error;
        return null;
      }
    },
    cancelSearch: () => { pending?.abort(); pending = null; },
  });
  picker.refresh();
}
