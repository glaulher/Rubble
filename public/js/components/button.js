import { escapeHtml } from '../core/utils.js';

var ICON_COLORS = {
  edit:   { bg: 'bg-blue-100',   hover: 'hover:bg-blue-200',   text: 'text-blue-600' },
  delete: { bg: 'bg-red-100',    hover: 'hover:bg-red-200',    text: 'text-red-500' },
  status: { bg: 'bg-amber-100',  hover: 'hover:bg-amber-200',  text: 'text-amber-600' },
  copy:   { bg: 'bg-violet-100', hover: 'hover:bg-violet-200', text: 'text-violet-600' },
  plan:   { bg: 'bg-yellow-100', hover: 'hover:bg-yellow-200', text: 'text-yellow-600' },
  termo:  { bg: 'bg-sky-100',    hover: 'hover:bg-sky-200',    text: 'text-sky-700' },
  baixa:  { bg: 'bg-blue-100',   hover: 'hover:bg-blue-200',   text: 'text-blue-600' },
  photos: { bg: 'bg-violet-100', hover: 'hover:bg-violet-200', text: 'text-violet-700' },
  launch:   { bg: 'bg-emerald-100', hover: 'hover:bg-emerald-200', text: 'text-emerald-700' },
  unlaunch: { bg: 'bg-amber-100',   hover: 'hover:bg-amber-200',   text: 'text-amber-700' }
};

var ICON_SVG = {
  edit: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>',
  delete: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>',
  copy: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>',
  plan: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>',
  termo: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>',
  baixa: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>',
  photos: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
  launch: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
  unlaunch: '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 14 4 9 9 4"/><path d="M20 20v-7a4 4 0 0 0-4-4H4"/></svg>'
};

var BUTTON_STYLES = {
  primary:   { bg: 'bg-emerald-300', hover: 'hover:bg-emerald-400', active: 'active:bg-emerald-500', text: 'text-emerald-800' },
  secondary: { bg: 'bg-sky-300',     hover: 'hover:bg-sky-400',     active: 'active:bg-sky-500',     text: 'text-sky-800' },
  submit:    { bg: 'bg-blue-300',    hover: 'hover:bg-blue-400',    active: 'active:bg-blue-500',    text: 'text-blue-800' },
  danger:    { bg: 'bg-red-300',     hover: 'hover:bg-red-400',     active: 'active:bg-red-500',     text: 'text-red-800' },
  neutral:   { bg: 'bg-slate-300',   hover: 'hover:bg-slate-400',   active: 'active:bg-slate-500',   text: 'text-slate-900' }
};

var BUTTON_SIZES = {
  sm: 'px-3 py-1.5 text-sm',
  md: 'px-4 py-2 text-sm',
  lg: 'px-5 py-2.5 text-base'
};

export function iconButtonHtml(type, tooltip, attrs, tooltipPos) {
  var c = ICON_COLORS[type] || ICON_COLORS.edit;
  var svg = ICON_SVG[type] || ICON_SVG.edit;
  var extraClass = (attrs && attrs.class) ? ' ' + attrs.class : '';
  var base = (tooltipPos === 'below' || tooltipPos === 'below-left') ? 'top-full mt-2 ' : 'bottom-full mb-2 ';
  var pos = tooltipPos === 'right'
    ? 'right-0 origin-bottom-right'
    : tooltipPos === 'below'
      ? 'left-1/2 -translate-x-1/2 origin-top'
      : tooltipPos === 'below-left'
        ? 'left-0 origin-top'
        : 'left-1/2 -translate-x-1/2 origin-bottom';

  var attrStr = '';
  if (attrs) {
    for (var k in attrs) {
      if (k === 'class') continue;
      attrStr += ' ' + k + '="' + escapeHtml(String(attrs[k])) + '"';
    }
  }

  return '<div class="relative group">' +
    '<button class="' + c.bg + ' ' + c.hover + ' ' + c.text + ' p-2 rounded-xl transition' + extraClass + '"' + attrStr + '>' +
      svg +
    '</button>' +
    '<span class="absolute ' + base + 'scale-0 group-hover:scale-100 ' + pos + ' transition-transform duration-200 bg-slate-900 text-white text-xs px-3 py-2 rounded-lg whitespace-nowrap shadow-lg border border-slate-600 z-50 pointer-events-none">' +
      escapeHtml(tooltip) +
    '</span>' +
  '</div>';
}

export function buttonHtml(type, label, attrs, size) {
  var style = BUTTON_STYLES[type] || BUTTON_STYLES.neutral;
  var sizeClass = BUTTON_SIZES[size] || BUTTON_SIZES.md;
  var extraClass = (attrs && attrs.class) ? ' ' + attrs.class : '';

  var attrStr = '';
  if (attrs) {
    for (var k in attrs) {
      if (k === 'class') continue;
      attrStr += ' ' + k + '="' + escapeHtml(String(attrs[k])) + '"';
    }
  }

  return '<button class="' + style.bg + ' ' + style.hover + ' ' + style.active + ' ' + style.text + ' ' + sizeClass + ' rounded-xl font-medium transition cursor-pointer' + extraClass + '"' + attrStr + '>' +
    escapeHtml(label) +
  '</button>';
}

