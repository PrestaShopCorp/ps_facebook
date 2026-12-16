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
    <p class="mb-1">
      1. {{ $t('configuration.messages.catalogConflictSteps.disconnect') }}
    </p>
    <p class="mb-1">
      2. {{ $t('configuration.messages.catalogConflictSteps.continue') }}
    </p>
    <p class="mb-2">
      3. {{ $t('configuration.messages.catalogConflictSteps.pickCatalog') }}
    </p>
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
