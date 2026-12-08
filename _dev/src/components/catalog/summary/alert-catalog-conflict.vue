<template>
  <b-alert
    show
    variant="danger"
  >
    <p>
      {{ $t('configuration.messages.catalogInConflictError', {
        shopName: shopNames.join(', '),
      }) }}
    </p>
    <ol class="mb-2 pl-3">
      <li>{{ $t('configuration.messages.catalogConflictSteps.disconnect') }}</li>
      <li>{{ $t('configuration.messages.catalogConflictSteps.continue') }}</li>
      <li>{{ $t('configuration.messages.catalogConflictSteps.pickCatalog') }}</li>
    </ol>
    <b-button
      variant="outline-danger"
      size="sm"
      @click="$emit('chooseAnotherCatalog')"
    >
      {{ $t('cta.chooseAnotherCatalog') }}
    </b-button>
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
