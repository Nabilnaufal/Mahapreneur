<template>
  <FinancePanel mode="admin" />
</template>

<script setup lang="ts">
definePageMeta({ layout: 'dashboard', requiresAuth: true, roles: ['SUPERADMIN'] });

useSeoMeta({ title: 'Keuangan Platform' });
</script>
