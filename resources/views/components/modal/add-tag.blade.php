<x-simple-modal name="add-tag" x-data="addTag">
    <x-slot name="title">
        Add Tag
    </x-slot>

    <x-slot name="content">
        <div class="flex flex-col">
            <label for="name" class="">Name</label>
            <input type="text" class="text-black form-control" id="input" placeholder="Name..."/>
        </div>
        <span class="text-red-500" x-text="error"></span>

        <div class="flex items-center gap-2 pb-2">
            <input type="checkbox" id="personal" class="w-4 h-4 text-black form-control"/>
            <label for="personal" class="">Personal?</label>
        </div>
    </x-slot>

    <x-slot name="buttons">
        <x-button variant="success" x-on:click="validate">Add</x-button>
        <x-button variant="danger" x-on:click="closeModal">Cancel</x-button>
    </x-slot>
</x-simple-modal>

<script>
    function addTag() {
        const input = document.getElementById('input');
        const personal = document.getElementById('personal');

        return {
            error: '',

            eventName()
            {

                if(this.context != null && this.context.event != null)
                {
                    return this.context.event;
                }
                return 'Selected'
            },

            validate() {
                const value = input.value.trim();
                console.log(personal.value);
                if(value == '')
                {
                    this.error = 'Tag cannot be empty';
                    return;
                }

                if(value.includes(' '))
                {
                    this.error = 'Tag cannot include empty space'
                    return;
                }

                if(value.length <= 2)
                {
                    this.error = 'Tag must contain more than 2 letter';
                    return;
                }
                Livewire.dispatch('tag' + this.eventName(), {data: {name: value, personal: personal.value}});
                this.closeModal();
            }
        }
    }
</script>
