<template>
  <b-card
    id="catalogExclusions"
    class="card m-3"
  >
    <div class="d-flex align-items-center mb-3">
      <b-button
        class="mr-3"
        variant="outline-secondary"
        @click="$router.push({name: 'Catalog'})"
      >
        <i class="material-icons material-icons-round">keyboard_backspace</i>
        {{ $t('catalogSummary.backButton') }}
      </b-button>
      <h1 class="mb-0">
        Products excluded from Meta
      </h1>
    </div>

    <p class="ps_gs-fz-16">
      Choose what must not be sent to Facebook and Instagram.
      Excluded products stay on sale in your shop.
    </p>

    <b-alert
      :show="justSaved"
      variant="success"
      dismissible
      @dismissed="justSaved = false"
    >
      Exclusions saved. Meta will be updated at the next synchronization,
      which starts in a few minutes.
    </b-alert>

    <b-row>
      <b-col
        md="5"
        class="mb-3"
      >
        <div class="exclusions-box">
          <h3>Categories</h3>
          <p class="text-muted">
            Subcategories and new products are excluded too.
            Based on each product's main category.
          </p>
          <div
            v-for="category in tree"
            :key="category.id"
            class="exclusions-line"
            :style="{paddingLeft: `${category.depth * 28}px`}"
          >
            <b-form-checkbox
              :checked="!!by(category.id)"
              :disabled="!!by(category.parent)"
              @change="toggle('categories', category.id)"
            >
              {{ category.name }}
            </b-form-checkbox>
            <span class="text-muted ml-auto text-nowrap">
              {{ category.count }} {{ category.count === 1 ? 'product' : 'products' }}
            </span>
          </div>
        </div>
      </b-col>

      <b-col
        md="7"
        class="mb-3"
      >
        <div class="exclusions-box">
          <h3>Single products</h3>
          <b-form-input
            v-model="search"
            type="search"
            class="mb-2"
            placeholder="Search by name, reference or ID"
            aria-label="Search by name, reference or ID"
          />
          <b-form-checkbox
            v-model="onlyExcluded"
            class="mb-2"
          >
            Show excluded only
          </b-form-checkbox>
          <div
            v-for="product in shown"
            :key="product.id"
            class="exclusions-line"
          >
            <b-form-checkbox
              :checked="!!by(product.category) || draft.products.includes(product.id)"
              :disabled="!!by(product.category)"
              :aria-label="`Exclude ${product.name}`"
              @change="toggle('products', product.id)"
            />
            <img
              :src="`/${product.image}-small_default/product.jpg`"
              alt=""
              width="40"
              height="40"
              class="mr-3"
            >
            <div>
              <div>{{ product.name }}</div>
              <small class="text-muted">
                ID {{ product.id }} - {{ product.reference }}
              </small>
            </div>
            <b-badge
              v-if="by(product.category)"
              variant="secondary"
              class="ml-auto"
            >
              Excluded by category: {{ by(product.category).name }}
            </b-badge>
            <b-badge
              v-else-if="draft.products.includes(product.id)"
              variant="warning"
              class="ml-auto"
            >
              Excluded
            </b-badge>
          </div>
          <p
            v-if="!shown.length"
            class="text-muted text-center py-4 mb-0"
          >
            No products found.
          </p>
        </div>
      </b-col>
    </b-row>

    <div class="d-flex align-items-center border-top pt-3">
      <strong>{{ total }} of {{ all }} products will not be sent to Meta</strong>
      <b-button
        class="ml-auto mr-2"
        variant="outline-secondary"
        :disabled="!changed"
        @click="reset"
      >
        Cancel
      </b-button>
      <b-button
        variant="primary"
        :disabled="!changed"
        @click="save"
      >
        Save
      </b-button>
    </div>
  </b-card>
</template>

<script lang="ts">
import {defineComponent} from 'vue';
import {
  categories, countExcluded, excludingCategory, products, saved, ShopCategory, ShopProduct,
} from './mock';

type TreeLine = ShopCategory & {depth: number; count: number};

const buildTree = (parent: number, depth = 0): TreeLine[] => categories
  .filter((c) => c.parent === parent)
  .flatMap((c) => [
    {...c, depth, count: countExcluded([c.id], [])},
    ...buildTree(c.id, depth + 1),
  ]);

export default defineComponent({
  name: 'ExclusionsPage',
  data() {
    return {
      tree: buildTree(2),
      all: products.length,
      search: '',
      onlyExcluded: false,
      justSaved: false,
      draft: {
        categories: [...saved.categories],
        products: [...saved.products],
      } as Record<'categories' | 'products', number[]>,
    };
  },
  computed: {
    total(): number {
      return countExcluded(this.draft.categories, this.draft.products);
    },
    changed(): boolean {
      const key = (v) => JSON.stringify([[...v.categories].sort(), [...v.products].sort()]);

      return key(this.draft) !== key(saved);
    },
    shown(): ShopProduct[] {
      const term = this.search.trim().toLowerCase();

      return products.filter((p) => (!term
          || `${p.name} ${p.reference}`.toLowerCase().includes(term) || `${p.id}` === term)
        && (!this.onlyExcluded || this.by(p.category) || this.draft.products.includes(p.id)));
    },
  },
  methods: {
    by(category: number): ShopCategory | undefined {
      return excludingCategory(category, this.draft.categories);
    },
    toggle(list: 'categories' | 'products', id: number): void {
      this.justSaved = false;
      this.draft[list] = this.draft[list].includes(id)
        ? this.draft[list].filter((i) => i !== id)
        : [...this.draft[list], id];
    },
    reset(): void {
      this.draft = {categories: [...saved.categories], products: [...saved.products]};
    },
    save(): void {
      saved.categories = [...this.draft.categories];
      saved.products = [...this.draft.products];
      this.reset();
      this.justSaved = true;
    },
  },
});
</script>

<style lang="scss" scoped>
.exclusions-box {
  height: 100%;
  padding: 1rem;
  border: 1px solid #dcdfe3;
  border-radius: 4px;
}

.exclusions-line {
  display: flex;
  align-items: center;
  min-height: 48px;
  border-bottom: 1px solid #eef0f2;

  &:last-child {
    border-bottom: 0;
  }
}
</style>
