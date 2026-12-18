import {
  ClassicEditor, Essentials, Paragraph, Heading, Bold, Italic, List, Link, CodeBlock, BlockQuote,
  ImageBlock, ImageInline, ImageInsertViaUrl, ImageUpload, ImageResize, ImageStyle, ImageToolbar,
  ImageCaption, ImageTextAlternative, Table, TableToolbar, FontColor, RemoveFormat, MediaEmbed,
  SimpleUploadAdapter, PendingActions, Mention,
} from 'ckeditor5';
import type { EditorConfig, MentionFeed, Translations } from 'ckeditor5';
import 'ckeditor5/ckeditor5.css';
import '../../scss/editor.scss';
import { csrfHeaders } from '../csrf';
import { mentionFeed, PlainMentions } from './mentions';
import { PlainSmileySuggestions, Smilies, smileyFeed, smiliesConfig } from './smilies';
import { translationNames } from './translation';

const translations = import.meta.glob([
  '/node_modules/ckeditor5/dist/translations/*.js',
  '!/node_modules/ckeditor5/dist/translations/*.umd.js',
]);

/** The public editor: what visitors write with in posts, comments and articles. */
export async function createEditor(textarea: HTMLTextAreaElement, dataset: DOMStringMap): Promise<ClassicEditor> {
  const { language = 'en', uploadUrl, mentionsUrl, smiliesUrl, toolbar = 'full' } = dataset;
  const locale = language.replaceAll('_', '-').toLowerCase();
  const translation = translationNames(locale)
    .map((name) => translations[`/node_modules/ckeditor5/dist/translations/${name}.js`])
    .find((load) => load !== undefined);
  const dictionary = translation ? (await translation() as { default: Translations }).default : null;
  const uiLanguage = dictionary ? Object.keys(dictionary)[0] : 'en';

  const plugins: NonNullable<EditorConfig['plugins']> = [
    Essentials, PendingActions, Paragraph, Heading, Bold, Italic, List, Link, CodeBlock, BlockQuote,
    ImageBlock, ImageInline, ImageInsertViaUrl, ImageResize, ImageStyle, ImageToolbar, ImageCaption,
    ImageTextAlternative, Table, TableToolbar, FontColor, RemoveFormat, MediaEmbed,
  ];
  if (uploadUrl) {
    plugins.push(ImageUpload, SimpleUploadAdapter);
  }
  const feeds: MentionFeed[] = [];
  if (mentionsUrl) {
    plugins.push(PlainMentions);
    feeds.push(mentionFeed(mentionsUrl));
  }
  if (smiliesUrl) {
    plugins.push(Smilies, PlainSmileySuggestions);
    feeds.push(smileyFeed(smiliesUrl));
  }
  if (feeds.length > 0) {
    plugins.push(Mention);
  }
  const smilies = smiliesUrl ? ['smilies'] : [];

  return ClassicEditor.create({
    attachTo: textarea,
    licenseKey: 'GPL',
    plugins,
    language: { ui: uiLanguage, content: locale },
    ui: { viewportOffset: { top: document.querySelector('.site-topbar')?.getBoundingClientRect().height ?? 0 } },
    translations: dictionary ? [dictionary] : [],
    toolbar: {
      items: toolbar === 'compact'
        ? ['bold', 'italic', ...smilies, 'link', 'bulletedList', 'numberedList', 'blockQuote', 'codeBlock']
        : [
          'heading', '|', 'bold', 'italic', ...smilies, 'link', 'fontColor', 'bulletedList', 'numberedList',
          'removeFormat', '|', 'codeBlock', ...(uploadUrl ? ['insertImage'] : []),
          'blockQuote', 'insertTable', 'mediaEmbed', 'undo', 'redo',
        ],
      shouldNotGroupWhenFull: toolbar === 'compact',
    },
    image: {
      styles: { options: ['alignLeft', 'alignCenter', 'alignRight'] },
      toolbar: ['imageStyle:alignLeft', 'imageStyle:alignCenter', 'imageStyle:alignRight', '|', 'imageTextAlternative'],
    },
    codeBlock: {
      languages: [
        { language: 'php', label: 'PHP', class: 'language-php line-numbers' },
        { language: 'css', label: 'CSS', class: 'language-css line-numbers' },
        { language: 'javascript', label: 'JavaScript', class: 'language-javascript line-numbers' },
        { language: 'html', label: 'HTML', class: 'language-html line-numbers' },
        { language: 'sql', label: 'SQL', class: 'language-sql line-numbers' },
        { language: 'xml', label: 'XML', class: 'language-xml line-numbers' },
      ],
    },
    table: { contentToolbar: ['tableColumn', 'tableRow', 'mergeTableCells'] },
    heading: {
      options: [
        { model: 'paragraph', title: 'Paragraph', class: 'ck-heading_paragraph' },
        { model: 'heading2', view: 'h2', title: 'Heading 2', class: 'ck-heading_heading2' },
        { model: 'heading3', view: 'h3', title: 'Heading 3', class: 'ck-heading_heading3' },
        { model: 'heading4', view: 'h4', title: 'Heading 4', class: 'ck-heading_heading4' },
      ],
    },
    ...(uploadUrl ? { simpleUpload: { uploadUrl, headers: { ...csrfHeaders(), 'X-Requested-With': 'XMLHttpRequest' } } } : {}),
    ...(feeds.length > 0 ? { mention: { feeds } } : {}),
    ...(smiliesUrl ? { siteSmilies: smiliesConfig(dataset) } : {}),
  });
}
