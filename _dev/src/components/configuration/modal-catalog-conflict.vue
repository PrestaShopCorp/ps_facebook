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
    <ol class="mb-0 pl-3">
      <li>{{ $t('configuration.messages.catalogConflictSteps.disconnect') }}</li>
      <li>{{ $t('configuration.messages.catalogConflictSteps.continue') }}</li>
      <li>{{ $t('configuration.messages.catalogConflictSteps.pickCatalog') }}</li>
    </ol>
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
