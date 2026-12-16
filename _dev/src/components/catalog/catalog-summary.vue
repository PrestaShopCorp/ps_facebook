<template>
  <loading-page-spinner v-if="loading" />
  <div
    v-else
    id="catalogSummary"
    :class="{'catalogSummary__disabled': !GET_CATALOG_PAGE_ENABLED}"
  >
    <alert-catalog-conflict
      v-if="catalogConflict.active"
      :shop-names="catalogConflict.shopNames"
      class="m-3"
      @chooseAnotherCatalog="onChooseAnotherCatalog"
    />

    <banner-catalog-sharing
      v-if="!GET_CATALOG_PAGE_ENABLED && !catalogConflict.active"
      :on-catalog-page="true"
      class="m-3"
    />

    <alert-sync-disabled
      v-if="GET_CATALOG_PAGE_ENABLED && !GET_SYNCHRONIZATION_ACTIVE && !catalogConflict.active"
      class="m-3"
    />

    <alert-sync-enabled
      v-if="showSyncEnabledAlert"
      class="m-3"
    />

    <export-catalog
      :validation="GET_SYNCHRONIZATION_SUMMARY"
      :export-done-once="GET_CATALOG_PAGE_ENABLED"
      :export-on="GET_SYNCHRONIZATION_ACTIVE"
      :catalog-id="GET_CATALOG_ID"
      class="m-3"
    />

    <excluded-products
      :active="GET_CATALOG_PAGE_ENABLED"
      class="m-3"
    />

    <category-matching
      :matching-progress="GET_CATEGORY_MATCHING_SUMMARY"
      :active="GET_CATALOG_PAGE_ENABLED"
      class="m-3"
    />

    <card-survey />
  </div>
</template>

<script lang="ts">
import {defineComponent} from 'vue';
import {mapGetters} from 'vuex';
import LoadingPageSpinner from '@/components/spinner/loading-page-spinner.vue';
import CatalogTabPages from '@/components/catalog/pages';
import ExportCatalog from '@/components/catalog/summary/export-catalog.vue';
import CategoryMatching from '@/components/catalog/summary/category-matching.vue';
import ExcludedProducts from '@/components/catalog/summary/excluded-products.vue';
import CardSurvey from '@/components/survey/card-survey.vue';
import GettersTypesCatalog from '@/store/modules/catalog/getters-types';
import GettersTypesOnboarding from '@/store/modules/onboarding/getters-types';
import BannerCatalogSharing from '@/components/catalog/summary/banner-catalog-sharing.vue';
import AlertCatalogConflict from './summary/alert-catalog-conflict.vue';
import AlertSyncDisabled from './summary/alert-sync-disabled.vue';
import AlertSyncEnabled from './summary/alert-sync-enabled.vue';
import {RequestState} from '@/store/types';
import {CatalogConflict} from '@/store/modules/catalog/state';

export default defineComponent({
  name: 'CatalogSummary',
  components: {
    AlertCatalogConflict,
    AlertSyncDisabled,
    AlertSyncEnabled,
    BannerCatalogSharing,
    CardSurvey,
    CategoryMatching,
    ExcludedProducts,
    ExportCatalog,
    LoadingPageSpinner,
  },
  data() {
    return {
      CatalogTabPages,
      showSyncEnabledAlert: false as boolean,
    };
  },
  computed: {
    loading(): boolean {
      return this.$store.state.catalog.warmedUp !== RequestState.SUCCESS;
    },
    catalogConflict(): CatalogConflict {
      return this.$store.state.catalog.catalogConflict;
    },
    ...mapGetters('catalog', [
      GettersTypesCatalog.GET_CATALOG_PAGE_ENABLED,
      GettersTypesCatalog.GET_SYNCHRONIZATION_ACTIVE,
      GettersTypesCatalog.GET_SYNCHRONIZATION_SUMMARY,
      GettersTypesCatalog.GET_CATEGORY_MATCHING_SUMMARY,
    ]),
    ...mapGetters('onboarding', [
      GettersTypesOnboarding.GET_CATALOG_ID,
    ]),
  },
  methods: {
    onChooseAnotherCatalog(): void {
      this.$router.push({
        name: 'Configuration',
        query: {chooseAnotherCatalog: '1'},
      });
    },
  },
  watch: {
    GET_SYNCHRONIZATION_ACTIVE(newValue: boolean): void {
      this.$segment.identify(this.$store.state.context?.appContext?.shopId, {
        psx_ps_product_catalog_exported_click: newValue,
      });

      if (!this.loading) {
        this.showSyncEnabledAlert = newValue;
      }
    },
  },
});
</script>
