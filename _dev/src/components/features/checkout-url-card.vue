<template>
  <b-card
    class="checkout-url-card mx-3 mb-3"
    no-body
  >
    <b-card-body class="p-3">
      <h3>{{ $t('integrate.checkoutUrl.title') }}</h3>
      <p>{{ $t('integrate.checkoutUrl.description') }}</p>
      <b-input-group>
        <b-form-input
          ref="url"
          :value="checkoutUrl"
          :aria-label="$t('integrate.checkoutUrl.label')"
          readonly
          @focus="$event.target.select()"
        />
        <b-input-group-append>
          <b-button
            variant="primary"
            @click="onCopy"
          >
            <span aria-live="polite">
              {{ $t(`integrate.checkoutUrl.${copied ? 'copied' : 'copyButton'}`) }}
            </span>
          </b-button>
        </b-input-group-append>
      </b-input-group>
      <p class="mt-3 mb-0">
        {{ $t('integrate.checkoutUrl.instructions') }}
        <b-link
          href="https://business.facebook.com/commerce"
          target="_blank"
        >
          {{ $t('integrate.checkoutUrl.openCommerceManager') }}
        </b-link>
      </p>
    </b-card-body>
  </b-card>
</template>

<script lang="ts">
import {defineComponent} from 'vue';
import {
  BButton, BCard, BCardBody, BFormInput, BInputGroup, BInputGroupAppend, BLink,
} from 'bootstrap-vue';

export default defineComponent({
  name: 'CheckoutUrlCard',
  components: {
    BButton,
    BCard,
    BCardBody,
    BFormInput,
    BInputGroup,
    BInputGroupAppend,
    BLink,
  },
  props: {
    checkoutUrl: {
      type: String,
      required: true,
    },
  },
  data() {
    return {
      copied: false,
    };
  },
  methods: {
    async onCopy() {
      try {
        await navigator.clipboard.writeText(this.checkoutUrl);
        this.copied = true;
      } catch {
        const input = (this.$refs.url as InstanceType<typeof BFormInput>).$el as HTMLInputElement;
        input.select();
        this.copied = document.execCommand('copy');
      }
      this.$segment.track('[FBK] Copy checkout URL', {
        module: 'ps_facebook',
      });
    },
  },
});
</script>
