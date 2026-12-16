<template>
  <b-card
    no-body
    class="catalogSummary__card"
  >
    <b-card-header class="d-flex align-items-start">
      <div>Products excluded from Meta</div>
      <b-button
        :variant="total ? 'outline-primary' : 'primary'"
        class="ml-auto text-nowrap"
        :disabled="!active"
        @click="$router.push({name: 'catalogExclusions'})"
      >
        {{ total ? 'Manage exclusions' : 'Exclude products' }}
      </b-button>
    </b-card-header>
    <b-card-body>
      <div class="ps_gs-fz-16">
        Keep products that break Meta's policies out of your Meta catalog.
        They stay on sale in your shop.
        <div
          v-if="total"
          class="mt-2 font-weight-600"
        >
          {{ total }} of {{ all }} products excluded
          (categories: {{ saved.categories.length }},
          single products: {{ saved.products.length }})
        </div>
      </div>
    </b-card-body>
  </b-card>
</template>

<script lang="ts">
import {defineComponent} from 'vue';
import {countExcluded, products, saved} from '../exclusions/mock';

export default defineComponent({
  name: 'ExcludedProducts',
  props: {
    active: {type: Boolean, required: true},
  },
  data() {
    return {saved, all: products.length};
  },
  computed: {
    total(): number {
      return countExcluded(this.saved.categories, this.saved.products);
    },
  },
});
</script>
