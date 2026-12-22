import './bootstrap';
import load from './darkmode';
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import collectionShow from './Images/collectionShow';
import folderPicker from './Images/FolderPicker';
import MultiSelect from './Images/MultiSelect';
import UploadPage from './Images/UploadPage';
import Modal from './Images/Modal';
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
    Alpine.data('folderPicker', folderPicker);
    Alpine.data('multiSelect', MultiSelect);
    Alpine.data('uploadPage', UploadPage)
    Alpine.data('modal', Modal)
});

Livewire.start()
