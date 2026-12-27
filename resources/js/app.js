import load from './darkmode';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import subfolderView from './Images/SubfolderView';
import sortChoice from './Images/SortChoice';
import imageGrid from './Images/ImageGrid';
import { watchNavigation } from './Images/NavigationRule';
import { watchHeader } from './Images/StickyHeader';
import { swipeNav } from './Images/Swipe';
import folderPicker from './Images/FolderPicker';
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
    Alpine.data('subfolderView', subfolderView);
    Alpine.data('sortChoice', sortChoice);
    Alpine.data('imageGrid', imageGrid);
    Alpine.data('swipeNav', swipeNav);
    Alpine.data('folderPicker', folderPicker);
    Alpine.data('uploadPage', UploadPage)
    Alpine.data('modal', Modal);
    Alpine.data('toastArea', toastArea);
});

// The endless grid restores its place only after Back/Forward/reload; any other navigation starts at the top (see NavigationRule.js).
// Before Livewire.start(), so a full page load has settled the places before a grid reads them.
watchNavigation();

Livewire.start()

watchHeader();
