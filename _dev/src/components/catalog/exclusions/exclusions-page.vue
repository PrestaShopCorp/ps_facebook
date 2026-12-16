<template>
  <b-card
    id="catalogExclusions"
    no-body
    class="m-3"
  >
    <b-card-body>
      <b-button
        class="float-left mr-3"
        variant="outline-secondary"
        @click="$router.push({name: 'Catalog'})"
      >
        <i class="material-icons material-icons-round">keyboard_backspace</i>
        {{ $t('catalogSummary.backButton') }}
      </b-button>
      <h1>Products excluded from Meta</h1>
      <p class="mt-4">
        Choose what must not be sent to Facebook and Instagram.
        Excluded products stay on sale in your shop.
      </p>

      <b-alert
        :show="justSaved"
        variant="success"
        dismissible
        @dismissed="justSaved = false"
      >
        Exclusions saved. Meta will be updated at the next synchronization.
      </b-alert>

      <section class="mt-4">
        <h3>Excluded categories</h3>
        <div class="exclusions-tree">
          <div class="exclusions-tree__actions">
            <b-button
              variant="link"
              class="p-0"
              @click="toggleAll"
            >
              <i class="material-icons">{{ closed.length ? 'expand_more' : 'expand_less' }}</i>
              {{ closed.length ? 'Expand' : 'Collapse' }}
            </b-button>
          </div>
          <div class="exclusions-tree__item">
            <span class="exclusions-tree__toggle" />
            <b-form-checkbox
              :checked="allCategories"
              :indeterminate="!allCategories && !!draft.categories.length"
              @change="toggleAllCategories"
            >
              All categories
            </b-form-checkbox>
          </div>
          <div
            v-for="category in visibleTree"
            :key="category.id"
            class="exclusions-tree__item"
            :style="{paddingLeft: `${(category.depth + 1) * 1.5}rem`}"
          >
            <button
              v-if="category.hasChildren"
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
              :disabled="!!by(category.parent)"
              :indeterminate="hasExcludedChild(category.id)"
              @change="toggle('categories', category.id)"
            >
              {{ category.name }} ({{ category.count }})
            </b-form-checkbox>
          </div>
        </div>
        <small class="form-text text-muted">
          Subcategories and products added later are excluded too.
          Only the main category of a product counts.
        </small>
      </section>

      <section class="mt-4">
        <h3>Products ({{ shown.length }})</h3>
        <b-table-simple responsive>
          <b-thead>
            <b-tr>
              <b-th>
                <b-form-checkbox
                  :checked="allShown"
                  :indeterminate="!allShown && shown.some(isExcluded)"
                  :disabled="!selectable.length"
                  @change="toggleShown"
                >
                  Exclude all
                </b-form-checkbox>
              </b-th>
              <b-th>ID</b-th>
              <b-th>Name</b-th>
              <b-th>Reference</b-th>
              <b-th>Category</b-th>
              <b-th>Meta catalog</b-th>
            </b-tr>
            <b-tr class="column-filters">
              <b-td />
              <b-td class="exclusions-filter-id">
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
              <b-td>
                <select
                  v-model="filters.status"
                  class="custom-select"
                  aria-label="Meta catalog"
                >
                  <option value="">
                    All
                  </option>
                  <option value="included">
                    Included
                  </option>
                  <option value="excluded">
                    Excluded
                  </option>
                </select>
              </b-td>
            </b-tr>
          </b-thead>
          <b-tbody>
            <b-tr v-if="!shown.length">
              <b-td
                colspan="6"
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
                  :disabled="!!by(product.category)"
                  :aria-label="`Exclude ${product.name}`"
                  @change="toggle('products', product.id)"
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
              <b-td class="align-middle">
                <template v-if="isExcluded(product)">
                  <b-badge variant="warning">
                    Excluded
                  </b-badge>
                  <small
                    v-if="by(product.category)"
                    class="text-muted ml-1"
                  >
                    by category {{ by(product.category).name }}
                  </small>
                </template>
                <b-badge
                  v-else
                  variant="success"
                >
                  Included
                </b-badge>
              </b-td>
            </b-tr>
          </b-tbody>
        </b-table-simple>
      </section>
    </b-card-body>

    <b-card-footer class="d-flex align-items-center justify-content-between">
      <b-button
        variant="outline-secondary"
        :disabled="!changed"
        @click="reset"
      >
        Cancel
      </b-button>
      <span>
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
  categories, countExcluded, excludingCategory, products, saved, ShopCategory, ShopProduct,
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
      tree: buildTree(2),
      all: products.length,
      closed: [] as number[],
      filters: {
        id: '', name: '', reference: '', category: '', status: '',
      },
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
    allCategories(): boolean {
      return this.tree.every((c) => !!this.by(c.id));
    },
    selectable(): ShopProduct[] {
      return this.shown.filter((p) => !this.by(p.category));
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
        id, name, reference, category, status,
      } = this.filters;

      return products.filter((p) => (!id.trim() || `${p.id}` === id.trim())
        && has(p.name, name)
        && has(p.reference, reference)
        && has(this.categoryName(p.category), category)
        && (!status || (status === 'excluded') === this.isExcluded(p)));
    },
  },
  methods: {
    by(category: number): ShopCategory | undefined {
      return excludingCategory(category, this.draft.categories);
    },
    isInside(id: number, parent: number): boolean {
      return id !== parent && !!excludingCategory(id, [parent]);
    },
    hasExcludedChild(id: number): boolean {
      return !this.by(id) && this.draft.categories.some((c) => this.isInside(c, id));
    },
    toggleAllCategories(checked: boolean): void {
      this.justSaved = false;
      this.draft.categories = checked
        ? this.tree.filter((c) => c.depth === 0).map((c) => c.id)
        : [];
    },
    toggleShown(checked: boolean): void {
      this.justSaved = false;
      const ids = this.selectable.map((p) => p.id);
      const others = this.draft.products.filter((id) => !ids.includes(id));
      this.draft.products = checked ? [...others, ...ids] : others;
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
        : this.tree.filter((c) => c.hasChildren).map((c) => c.id);
    },
    toggle(list: 'categories' | 'products', id: number): void {
      this.justSaved = false;
      this.draft[list] = this.draft[list].includes(id)
        ? this.draft[list].filter((i) => i !== id)
        : [...this.draft[list].filter((i) => list !== 'categories' || !this.isInside(i, id)), id];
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
