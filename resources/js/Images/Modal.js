export default (name) => ({
    isOpen: false,
    name: name,
    context: [],
    level: 0,

    open(context) {
        if(this.isOpen) return;
        Alpine.store('modalManagement').openModal(this);
        this.isOpen = true;
        this.context = context;
    },

    closeModal() {
        if(!Alpine.store('modalManagement').isActive(this)) console.log('Tried to close not active modal');
        Alpine.store('modalManagement').closeActiveModal();
        this.isOpen = false;
        this.context = [];
    },

    init() {
        // Kept so destroy() can remove them. Without that, every in-app visit (wire:navigate) to a page with this
        // modal left another live copy answering the same event: one click opened it several times, one close
        // undid only one, and the dimmed backdrop stayed.
        this.onModalOpen = (event) => {
            if(event.detail.name === this.name)
            {
                this.open(event.detail.context);
            }
        };

        this.onModalClose = (event) => {
            if(event.detail.name === this.name && this.isOpen)
            {
                this.closeModal();
            }
        };

        document.addEventListener('modalOpen', this.onModalOpen);
        document.addEventListener('modalClose', this.onModalClose);
    },

    // Alpine calls this when the page is removed. A modal that is still open gives its place back.
    destroy() {
        document.removeEventListener('modalOpen', this.onModalOpen);
        document.removeEventListener('modalClose', this.onModalClose);
        if(this.isOpen)
        {
            Alpine.store('modalManagement').closeActiveModal();
            this.isOpen = false;
        }
    }
});
