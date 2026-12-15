<template>
  <ps-modal
    :title="$t('configuration.modal.catalogNotice.title')"
    @ok="$emit('continue')"
    @hidden="$emit('hidden')"
    visible
  >
    <p>
      {{ $t('configuration.modal.catalogNotice.otherShops', {
        shopName: shopNames.join(', '),
      }) }}
    </p>
    <p class="font-weight-700">
      {{ $t('configuration.modal.catalogNotice.prefill', {
        shopName: shopNames.join(', '),
      }) }}
    </p>
    <template slot="modal-ok">
      {{ $t('cta.continueToFacebook') }}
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
  name: 'ModalCatalogNotice',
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
