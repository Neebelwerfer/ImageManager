import './bootstrap';
import load from './darkmode';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import collectionShow from './Images/collectionShow';
import subfolderView from './Images/SubfolderView';
import imageGrid from './Images/ImageGrid';
import { forgetAllPlaces } from './Images/GridLogic';
import { watchHeader } from './Images/StickyHeader';
import { swipeNav } from './Images/Swipe';
import folderPicker from './Images/FolderPicker';
import MultiSelect from './Images/MultiSelect';
import UploadPage from './Images/UploadPage';
import Modal from './Images/Modal';
import { toastArea } from './Images/Toast';
import ModalManagement from './Images/ModalManagement';

document.addEventListener('livewire:navigated', () => {
    load();
})

Livewire.on('reloadPage', () => {
    location.reload();
});


document.addEventListener('livewire:init', () => {
    Alpine.store('modalManagement', ModalManagement);
    Alpine.data('collectionShow', collectionShow);
    Alpine.data('subfolderView', subfolderView);
    Alpine.data('imageGrid', imageGrid);
    Alpine.data('swipeNav', swipeNav);
    Alpine.data('folderPicker', folderPicker);
    Alpine.data('multiSelect', MultiSelect);
    Alpine.data('uploadPage', UploadPage)
    Alpine.data('modal', Modal);
    Alpine.data('toastArea', toastArea);
});

// Back/Forward between the entries of one grid page (the list and its ?image= entries) belongs to the grid: Livewire would swap
// in its saved copy of the page, reloading the grid and losing the scroll. This listener must come BEFORE Livewire's own
// (listeners of one target run in the order they were added), so it is registered here, before Livewire.start().
window.addEventListener('popstate', (event) => { if (window.__gridPopHandler?.(event)) event.stopImmediatePropagation(); });

Livewire.start()

// The endless grid restores its place only after Back/Forward: any click on a link first forgets the remembered places, so a
// page opened through a link starts at the top. A link marked data-keep-place (the image page's Back) leaves them. (The grid itself saves its place when the page is left, after that click.)
document.addEventListener('click', (event) => { const link = event.target.closest?.('a[href]'); if (link && !link.hasAttribute('data-keep-place')) forgetAllPlaces(window.sessionStorage); }, true);

watchHeader();
