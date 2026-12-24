export default (selectedImagesArray) => ({
    selectedImages: selectedImagesArray,
    selected: 0,
    allSelected: false, // read by the Select All / Deselect All buttons before anything was ticked

    selectAll(select)
    {
        Object.keys(this.selectedImages).forEach(key => {
            this.selectedImages[key] = select;
        });

        this.selected = select ? Object.keys(this.selectedImages).length : 0;
        this.allSelected = select;
    },

    changeSelectMode()
    {
        this.$wire.editMode = !this.$wire.editMode;

        if(this.$wire.editMode == false)
        {
            this.selectAll(false);
        }
    },

    onClick(index, action)
    {
        if(this.$wire.editMode)
        {
            let wasSelected = this.selectedImages[index]
            this.selectedImages[index] = !wasSelected;

            this.selected += wasSelected ? -1 : 1;
        }
        else
        {
            action();
        }
    },

    // The ticked images, for the bulk actions (Options menu). The server checks every id again.
    selectedUuids()
    {
        return Object.keys(this.selectedImages).filter((uuid) => this.selectedImages[uuid]);
    },

    // The pickers answer with the chosen entry; an empty answer from the category picker means "None".
    applyCategory(selection)
    {
        const uuids = this.selectedUuids();
        if(uuids.length === 0) return;
        const id = selection && selection.id ? Number(selection.id) : null;
        this.$wire.setCategoryOfSelected(uuids, id);
    },

    applyAlbum(selection)
    {
        const uuids = this.selectedUuids();
        if(uuids.length === 0 || !selection || !selection.id) return;
        this.$wire.addSelectedToFolder(uuids, Number(selection.id));
    },

    isAllSelected(){
        return this.selected == this.selectedImages.length;
    },

    isNoneSelected(){
        return this.selected == 0;
    }
});
