<template>
  <b-alert
    show
    variant="danger"
  >
    <p class="mb-0">
      {{ $t('configuration.messages.catalogInConflictError', {
        shopName: shopNames.join(', '),
      }) }}
    </p>
  </b-alert>
</template>

<script lang="ts">
import {defineComponent, PropType} from 'vue';

export default defineComponent({
  name: 'AlertCatalogConflict',
  props: {
    shopNames: {
      type: Array as PropType<string[]>,
      required: true,
    },
  },
});
</script>
