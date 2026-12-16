export interface ShopCategory {
  id: number;
  parent: number;
  name: string;
  products: number;
}

export interface ExclusionProduct {
  id: number;
  name: string;
  reference: string;
  categoryId: number;
  category: string;
}

export interface Exclusions {
  categoryIds: number[];
  productIds: number[];
}

export interface CategoryIndex {
  root: number;
  list: ShopCategory[];
  byId: Map<number, ShopCategory>;
  children: Map<number, number[]>;
}

export type CategoryOf = (productId: number) => number | undefined;

export type LoadCategoryProductIds = (categoryId: number) => Promise<number[]>;

export const indexCategories = (list: ShopCategory[]): CategoryIndex => {
  const byId = new Map<number, ShopCategory>();
  const children = new Map<number, number[]>();

  list.forEach((category) => byId.set(category.id, category));
  list.forEach((category, position) => {
    if (!position || !byId.has(category.parent)) {
      return;
    }
    children.set(category.parent, [...(children.get(category.parent) ?? []), category.id]);
  });

  return {
    root: list.length ? list[0].id : 0,
    list,
    byId,
    children,
  };
};

const ancestry = (index: CategoryIndex, id: number): number[] => {
  const chain: number[] = [];
  let current = index.byId.get(id);

  while (current && !chain.includes(current.id)) {
    chain.push(current.id);
    current = current.id === index.root ? undefined : index.byId.get(current.parent);
  }
  return chain;
};

export const excludingCategory = (
  index: CategoryIndex,
  id: number,
  excluded: number[] | Set<number>,
): ShopCategory | undefined => {
  const has = Array.isArray(excluded)
    ? (c: number) => excluded.includes(c)
    : (c: number) => excluded.has(c);
  const owner = ancestry(index, id).find(has);

  return owner === undefined ? undefined : index.byId.get(owner);
};

export const isInside = (index: CategoryIndex, id: number, parent: number): boolean => ancestry(
  index, id,
).includes(parent);

export const subtree = (index: CategoryIndex, id: number): number[] => {
  const ids: number[] = [];
  const stack = index.byId.has(id) ? [id] : [];

  while (stack.length) {
    const current = stack.pop() as number;

    ids.push(current);
    stack.push(...(index.children.get(current) ?? []));
  }
  return ids;
};

export const coveredCategories = (index: CategoryIndex, categoryIds: number[]): Set<number> => {
  const covered = new Set<number>();

  categoryIds.forEach((id) => subtree(index, id).forEach((c) => covered.add(c)));
  return covered;
};

export const partialCategories = (
  index: CategoryIndex,
  state: Exclusions,
  categoryOf: CategoryOf,
): Set<number> => {
  const partial = new Set<number>();

  state.categoryIds.forEach((id) => ancestry(index, id).slice(1).forEach((c) => partial.add(c)));
  state.productIds.forEach((id) => {
    const category = categoryOf(id);

    if (category !== undefined) {
      ancestry(index, category).forEach((c) => partial.add(c));
    }
  });
  return partial;
};

export const productCount = (index: CategoryIndex, id: number): number => subtree(index, id)
  .reduce((sum, c) => sum + (index.byId.get(c)?.products ?? 0), 0);

export const countExcluded = (index: CategoryIndex, state: Exclusions): number => {
  const covered = coveredCategories(index, state.categoryIds);
  let sum = state.productIds.length;

  covered.forEach((c) => {
    sum += index.byId.get(c)?.products ?? 0;
  });
  return sum;
};

const unique = (ids: number[]): number[] => Array.from(new Set(ids));

const split = async (
  index: CategoryIndex,
  state: Exclusions,
  id: number,
  loadCategoryProductIds: LoadCategoryProductIds,
): Promise<Exclusions> => {
  const direct = await loadCategoryProductIds(id);

  return {
    categoryIds: unique([
      ...state.categoryIds.filter((c) => c !== id),
      ...(index.children.get(id) ?? []),
    ]),
    productIds: unique([...state.productIds, ...direct]),
  };
};

const release = async (
  index: CategoryIndex,
  state: Exclusions,
  category: number,
  keepCategory: boolean,
  loadCategoryProductIds: LoadCategoryProductIds,
): Promise<Exclusions> => {
  const owner = excludingCategory(index, category, state.categoryIds);

  if (!owner || (keepCategory && owner.id === category)) {
    return state;
  }
  const next = await split(index, state, owner.id, loadCategoryProductIds);

  return release(index, next, category, keepCategory, loadCategoryProductIds);
};

export const setCategory = async (
  index: CategoryIndex,
  state: Exclusions,
  id: number,
  excluded: boolean,
  categoryOf: CategoryOf,
  loadCategoryProductIds: LoadCategoryProductIds,
): Promise<Exclusions> => {
  if (excluded && excludingCategory(index, id, state.categoryIds)) {
    return state;
  }
  const next = await release(index, state, id, true, loadCategoryProductIds);
  const inside = coveredCategories(index, [id]);

  return {
    categoryIds: [
      ...next.categoryIds.filter((c) => !inside.has(c)),
      ...(excluded ? [id] : []),
    ],
    productIds: next.productIds.filter((p) => {
      const category = categoryOf(p);

      return category === undefined || !inside.has(category);
    }),
  };
};

export const setProducts = async (
  index: CategoryIndex,
  state: Exclusions,
  ids: number[],
  excluded: boolean,
  categoryOf: CategoryOf,
  loadCategoryProductIds: LoadCategoryProductIds,
): Promise<Exclusions> => {
  if (excluded) {
    const covered = coveredCategories(index, state.categoryIds);
    const stored = new Set(state.productIds);
    const added = unique(ids).filter((p) => {
      const category = categoryOf(p);

      return !stored.has(p) && (category === undefined || !covered.has(category));
    });

    return {...state, productIds: [...state.productIds, ...added]};
  }
  const categories = unique(ids.map(categoryOf).filter((c): c is number => c !== undefined));
  const next = await categories.reduce(
    async (pending: Promise<Exclusions>, category) => release(
      index, await pending, category, false, loadCategoryProductIds,
    ),
    Promise.resolve(state),
  );
  const removed = new Set(ids);

  return {...next, productIds: next.productIds.filter((p) => !removed.has(p))};
};
