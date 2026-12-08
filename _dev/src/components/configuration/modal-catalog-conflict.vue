<template>
  <ps-modal
    :title="$t('configuration.modal.catalogConflict.title')"
    ok-variant="danger"
    @ok="$emit('chooseAnotherCatalog')"
    @hidden="$emit('hidden')"
    visible
  >
    <p>
      {{ $t('configuration.modal.catalogConflict.description', {
        shopName: shopNames.join(', '),
      }) }}
    </p>
    <p class="mb-1">
      1. {{ $t('configuration.messages.catalogConflictSteps.disconnect') }}
    </p>
    <p class="mb-1">
      2. {{ $t('configuration.messages.catalogConflictSteps.continue') }}
    </p>
    <p class="mb-0">
      3. {{ $t('configuration.messages.catalogConflictSteps.pickCatalog') }}
    </p>
    <template slot="modal-ok">
      {{ $t('cta.chooseAnotherCatalog') }}
    </template>
    <template slot="modal-cancel">
      {{ $t('cta.cancel') }}
    </template>
  </ps-modal>
</template>

<script lang="ts">
import {defineComponent, PropType} from 'vue';
import PsModal from '@/components/commons/ps-modal.vue';

export default defineComponent({
  name: 'ModalCatalogConflict',
  components: {
    PsModal,
  },
  props: {
    shopNames: {
      type: Array as PropType<string[]>,
      required: true,
    },
  },
});
</script>
