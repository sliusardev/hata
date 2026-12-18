import hataChart from './chart-widget.js';
import contentWidth from './content-width.js';
import copyText from './copy-text.js';
import formTabs from './form-tabs.js';
import mediaCropper from './media-cropper.js';
import { emptyClick, escapeKey } from './media-details-close.js';
import { checkMediaDirect, probeOnLoad } from './media-direct-probe.js';
import mediaDragStart from './media-drag.js';
import * as mediaFolderDrag from './media-folder-drag.js';
import { mediaFolderTiles } from './media-folder-drag.js';
import mediaMarquee from './media-marquee.js';
import mediaUploader from './media-uploader.js';
import menuItems from './menu-items.js';
import hataNotice from './notice-widget.js';
import { hataToasts, notify } from './notifications.js';
import positionsUndo from './positions-undo.js';
import { adminForm } from './record-form.js';
import richText from './rich-text-field.js';
import searchableSelect from './searchable-select.js';
import { sortableRows, sortableTree } from './sortable.js';

window.Hata ??= {};
window.Hata.notify = notify;
window.copyText = copyText;
window.mediaDragStart = mediaDragStart;
window.mediaFolderDrag = mediaFolderDrag;
window.mediaDetailsClose = { emptyClick, escapeKey };
window.checkMediaDirect = checkMediaDirect;

probeOnLoad();
contentWidth();

document.addEventListener('alpine:init', () => {
    window.Alpine.data('formTabs', formTabs);
    window.Alpine.data('hataChart', hataChart);
    window.Alpine.data('hataNotice', hataNotice);
    window.Alpine.data('hataToasts', hataToasts);
    window.Alpine.data('mediaCropper', mediaCropper);
    window.Alpine.data('mediaFolderTiles', mediaFolderTiles);
    window.Alpine.data('mediaMarquee', mediaMarquee);
    window.Alpine.data('mediaUploader', mediaUploader);
    window.Alpine.data('menuItems', menuItems);
    window.Alpine.data('adminForm', adminForm);
    window.Alpine.data('positionsUndo', positionsUndo);
    window.Alpine.data('richText', richText);
    window.Alpine.data('searchableSelect', searchableSelect);
    window.Alpine.data('sortableRows', sortableRows);
    window.Alpine.data('sortableTree', sortableTree);
});
