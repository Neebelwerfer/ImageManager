export default (name) => {
    // Kept in this closure, NOT on `this`: a modal inside another modal (the "create" modal sits inside the picker)
    // shares Alpine's scope chain with it, and `this.onModalOpen = ...` in the inner one then overwrote the outer one's
    // handler. The outer handler could never be removed again and kept answering after its page was gone: a second
    // copy opened, and the backdrop stayed over the page.
    let onModalOpen = null;
    let onModalClose = null;

    return {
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
            // A second close (a second click while the fade-out still shows the row, a click-away, a key) must change
            // nothing: it used to pop another modal off the stack and leave the backdrop out of step with what is open.
            if(!this.isOpen) return;
            if(!Alpine.store('modalManagement').isActive(this)) return;
            Alpine.store('modalManagement').closeActiveModal();
            this.isOpen = false;
            this.context = [];
        },

        init() {
            // Removed again in destroy(). Without that, every in-app visit (wire:navigate) to a page with this modal
            // left another live copy answering the same event: one click opened it several times, one close undid only
            // one, and the dimmed backdrop stayed.
            onModalOpen = (event) => {
                if(event.detail.name === this.name)
                {
                    this.open(event.detail.context);
                }
            };

            onModalClose = (event) => {
                if(event.detail.name === this.name && this.isOpen)
                {
                    this.closeModal();
                }
            };

            document.addEventListener('modalOpen', onModalOpen);
            document.addEventListener('modalClose', onModalClose);
        },

        // Alpine calls this when the page is removed. A modal that is still open gives its place back.
        destroy() {
            document.removeEventListener('modalOpen', onModalOpen);
            document.removeEventListener('modalClose', onModalClose);
            if(this.isOpen)
            {
                Alpine.store('modalManagement').closeActiveModal();
                this.isOpen = false;
            }
        }
    };
};
