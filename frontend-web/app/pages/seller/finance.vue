<template>
  <FinancePanel mode="seller" />
</template>

<script setup lang="ts">
definePageMeta({ layout: 'dashboard', requiresAuth: true, roles: ['SELLER'] });

useSeoMeta({ title: 'Keuangan Toko' });
</script>
