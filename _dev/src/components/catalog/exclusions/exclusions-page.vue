<template>
  <b-card
    id="catalogExclusions"
    no-body
    class="exclusions m-3"
  >
    <b-card-body>
      <div class="d-flex align-items-center">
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
      <p class="exclusions__block">
        Choose what must not be sent to Facebook and Instagram.
        Excluded products stay on sale in your shop.
      </p>

      <section class="exclusions__block">
        <h3>Excluded categories</h3>
        <div class="exclusions-tree">
          <div class="exclusions-tree__actions">
            <b-button
              variant="link"
              class="p-0 text-body font-weight-normal"
              @click="toggleAll"
            >
              <i class="material-icons">{{ closed.length ? 'expand_more' : 'expand_less' }}</i>
              {{ closed.length ? 'Expand' : 'Collapse' }}
            </b-button>
          </div>
          <div
            v-for="category in visibleTree"
            :key="category.id"
            class="exclusions-tree__item"
            :style="{paddingLeft: `${category.depth * 1.5}rem`}"
          >
            <button
              v-if="category.hasChildren && category.depth"
              type="button"
              class="exclusions-tree__toggle"
              :aria-expanded="`${!closed.includes(category.id)}`"
              :aria-label="category.name"
              @click="toggleBranch(category.id)"
            >
              <i class="material-icons">
                {{ closed.includes(category.id) ? 'chevron_right' : 'expand_more' }}
              </i>
            </button>
            <span
              v-else
              class="exclusions-tree__toggle"
            />
            <b-form-checkbox
              :checked="!!by(category.id)"
              :indeterminate="isPartial(category.id)"
              @change="toggleCategory(category.id, $event)"
            >
              {{ category.name }} ({{ category.count }})
            </b-form-checkbox>
          </div>
        </div>
        <small class="exclusions__help d-block text-muted">
          A ticked category also excludes products added to it later.
          A dash means only products or subcategories inside it are excluded,
          not the category itself.
          Only the main category of a product counts.
        </small>
      </section>

      <section class="exclusions__block">
        <h3>Excluded products ({{ total }})</h3>
        <b-table-simple responsive>
          <b-thead>
            <b-tr>
              <b-th class="exclusions__check-column">
                <b-form-checkbox
                  :checked="allShown"
                  :indeterminate="!allShown && shown.some(isExcluded)"
                  :disabled="!shown.length"
                  @change="toggleShown"
                >
                  Exclude all
                </b-form-checkbox>
              </b-th>
              <b-th>ID</b-th>
              <b-th>Name</b-th>
              <b-th>Reference</b-th>
              <b-th>Category</b-th>
            </b-tr>
            <b-tr class="column-filters">
              <b-td />
              <b-td class="exclusions__id-column">
                <b-form-input
                  v-model="filters.id"
                  placeholder="ID"
                  aria-label="Search ID"
                />
              </b-td>
              <b-td>
                <b-form-input
                  v-model="filters.name"
                  placeholder="Search name"
                  aria-label="Search name"
                />
              </b-td>
              <b-td>
                <b-form-input
                  v-model="filters.reference"
                  placeholder="Search reference"
                  aria-label="Search reference"
                />
              </b-td>
              <b-td>
                <b-form-input
                  v-model="filters.category"
                  placeholder="Search category"
                  aria-label="Search category"
                />
              </b-td>
            </b-tr>
          </b-thead>
          <b-tbody>
            <b-tr v-if="!shown.length">
              <b-td
                colspan="5"
                class="text-center text-muted"
              >
                No products found.
              </b-td>
            </b-tr>
            <b-tr
              v-for="product in shown"
              :key="product.id"
            >
              <b-td class="align-middle">
                <b-form-checkbox
                  :checked="isExcluded(product)"
                  :aria-label="`Exclude ${product.name}`"
                  @change="toggleProducts([product.id], $event)"
                />
              </b-td>
              <b-td class="align-middle">
                {{ product.id }}
              </b-td>
              <b-td class="align-middle">
                {{ product.name }}
              </b-td>
              <b-td class="align-middle">
                {{ product.reference }}
              </b-td>
              <b-td class="align-middle">
                {{ categoryName(product.category) }}
              </b-td>
            </b-tr>
          </b-tbody>
        </b-table-simple>
      </section>
    </b-card-body>

    <b-card-footer class="exclusions__footer d-flex align-items-center justify-content-between">
      <b-button
        variant="outline-secondary"
        :disabled="!changed"
        @click="reset"
      >
        Cancel
      </b-button>
      <span role="status">
        <span
          v-if="justSaved"
          class="text-success mr-2"
        >Saved.</span>
        {{ total }} of {{ all }} products excluded
        <b-button
          v-if="draft.categories.length || draft.products.length"
          variant="link"
          class="p-0 ml-2"
          @click="clearAll"
        >
          Clear all
        </b-button>
      </span>
      <b-button
        variant="primary"
        :disabled="!changed"
        @click="save"
      >
        Save
      </b-button>
    </b-card-footer>
  </b-card>
</template>

<script lang="ts">
import {defineComponent} from 'vue';
import {
  categories, countExcluded, excludingCategory, Exclusions, isInside, products, ROOT, saved,
  setCategory, setProducts, ShopCategory, ShopProduct,
} from './mock';

type TreeLine = ShopCategory & {depth: number; count: number; hasChildren: boolean};

const buildTree = (parent: number, depth = 0): TreeLine[] => categories
  .filter((c) => c.parent === parent)
  .flatMap((c) => [
    {
      ...c,
      depth,
      count: countExcluded([c.id], []),
      hasChildren: categories.some((child) => child.parent === c.id),
    },
    ...buildTree(c.id, depth + 1),
  ]);

export default defineComponent({
  name: 'ExclusionsPage',
  data() {
    return {
      tree: buildTree(1),
      all: products.length,
      closed: [] as number[],
      filters: {
        id: '', name: '', reference: '', category: '',
      },
      justSaved: false,
      draft: {
        categories: [...saved.categories],
        products: [...saved.products],
      } as Exclusions,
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
    filtered(): boolean {
      return Object.values(this.filters).some((term) => !!term.trim());
    },
    allShown(): boolean {
      return !!this.shown.length && this.shown.every(this.isExcluded);
    },
    visibleTree(): TreeLine[] {
      return this.tree.filter((c) => !excludingCategory(c.parent, this.closed));
    },
    shown(): ShopProduct[] {
      const has = (value: string, term: string) => value.toLowerCase()
        .includes(term.trim().toLowerCase());
      const {
        id, name, reference, category,
      } = this.filters;

      return products.filter((p) => (!id.trim() || `${p.id}` === id.trim())
        && has(p.name, name)
        && has(p.reference, reference)
        && has(this.categoryName(p.category), category));
    },
  },
  methods: {
    by(category: number): ShopCategory | undefined {
      return excludingCategory(category, this.draft.categories);
    },
    isPartial(id: number): boolean {
      return !this.by(id) && (this.draft.categories.some((c) => isInside(c, id))
        || products.some((p) => this.draft.products.includes(p.id) && isInside(p.category, id)));
    },
    toggleCategory(id: number, excluded: boolean): void {
      this.justSaved = false;
      this.draft = setCategory(this.draft, id, excluded);
    },
    toggleProducts(ids: number[], excluded: boolean): void {
      this.justSaved = false;
      this.draft = setProducts(this.draft, ids, excluded);
    },
    toggleShown(excluded: boolean): void {
      if (this.filtered) {
        this.toggleProducts(this.shown.map((p) => p.id), excluded);
      } else {
        this.toggleCategory(ROOT, excluded);
      }
    },
    clearAll(): void {
      this.justSaved = false;
      this.draft = {categories: [], products: []};
    },
    isExcluded(product: ShopProduct): boolean {
      return !!this.by(product.category) || this.draft.products.includes(product.id);
    },
    categoryName(id: number): string {
      return categories.find((c) => c.id === id)?.name ?? '';
    },
    toggleBranch(id: number): void {
      this.closed = this.closed.includes(id)
        ? this.closed.filter((i) => i !== id)
        : [...this.closed, id];
    },
    toggleAll(): void {
      this.closed = this.closed.length
        ? []
        : this.tree.filter((c) => c.hasChildren && c.depth).map((c) => c.id);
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
