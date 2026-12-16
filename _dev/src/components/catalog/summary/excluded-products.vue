<template>
  <b-card
    no-body
    class="catalogSummary__card"
  >
    <b-card-header class="d-flex align-items-start">
      <div>{{ $t('catalogExclusions.title') }}</div>
      <b-button
        :variant="total ? 'outline-primary' : 'primary'"
        class="ml-auto text-nowrap"
        :disabled="!active"
        @click="$router.push({name: 'catalogExclusions'})"
      >
        {{ $t(total ? 'catalogExclusions.manageButton' : 'catalogExclusions.excludeButton') }}
      </b-button>
    </b-card-header>
    <b-card-body>
      <div class="ps_gs-fz-16">
        {{ $t('catalogExclusions.summaryIntro') }}
        <div
          v-if="total"
          class="mt-2 font-weight-600"
        >
          {{ $t('catalogExclusions.excludedCount', {count: total, all}) }}
        </div>
      </div>
    </b-card-body>
  </b-card>
</template>

<script lang="ts">
import {defineComponent} from 'vue';
import {fetchShop} from '@/lib/api/shopClient';
import {
  countExcluded, Exclusions, indexCategories, productCount, ShopCategory,
} from '../exclusions/selection';

export default defineComponent({
  name: 'ExcludedProducts',
  props: {
    active: {type: Boolean, required: true},
  },
  data() {
    return {
      total: 0,
      all: 0,
    };
  },
  watch: {
    active: {
      immediate: true,
      handler(active: boolean) {
        if (active) {
          this.load();
        }
      },
    },
  },
  methods: {
    async load(): Promise<void> {
      try {
        const [categories, saved] = await Promise.all([
          fetchShop('GetExclusionCategories'),
          fetchShop('GetProductExclusions'),
        ]);
        const index = indexCategories(categories as ShopCategory[]);
        const {categoryIds, productIds} = saved as Exclusions;
        const known = productIds.length
          ? (await fetchShop('GetExclusionProductIds', {productIds})).categories
          : {};

        this.total = countExcluded(index, {
          categoryIds,
          productIds: productIds.filter((id) => `${id}` in known),
        });
        this.all = productCount(index, index.root);
      } catch (error) {
        console.error(error);
        this.total = 0;
      }
    },
  },
});
</script>
