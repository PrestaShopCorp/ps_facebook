<template>
  <ps-modal
    :title="$t('configuration.modal.catalogNotice.title')"
    :ok-disabled="preparing"
    @ok="$emit('continue')"
    @hidden="$emit('hidden')"
    visible
  >
    <p>
      {{ $t('configuration.modal.catalogNotice.otherShops', {
        shopName: shopNames.join(', '),
      }) }}
    </p>
    <p
      v-if="preparing"
      class="font-weight-700"
    >
      {{ $t('configuration.modal.catalogNotice.preparing') }}
    </p>
    <p
      v-else-if="preparedCatalogName"
      class="font-weight-700"
    >
      {{ $t('configuration.modal.catalogNotice.prepared', {
        catalogName: preparedCatalogName,
        shopName: shopNames.join(', '),
      }) }}
    </p>
    <p
      v-else
      class="font-weight-700"
    >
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
    preparing: {
      type: Boolean,
      required: false,
      default: false,
    },
    preparedCatalogName: {
      type: String as PropType<string|null>,
      required: false,
      default: null,
    },
  },
});
</script>
