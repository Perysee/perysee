<script setup>
import { onBeforeUnmount, onMounted, ref } from "vue";
import { scene } from "../../home/ascii-dome.mjs";
const art = ref(null);
let timer = null;
let observer = null;
let visible = true;
let frame = 0;
// 320 x 34 characters, redrawn ten times a second while on screen; one still frame when motion is reduced.
const draw = () => art.value && (art.value.textContent = scene(frame, 320, 34));
onMounted(() => {
    draw();
    if (matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    observer = new IntersectionObserver(([entry]) => (visible = entry.isIntersecting));
    observer.observe(art.value);
    timer = setInterval(() => {
        if (document.hidden || !visible) return;
        frame += 1;
        draw();
    }, 100);
});
onBeforeUnmount(() => {
    clearInterval(timer);
    observer?.disconnect();
});
</script>
<template>
    <div class="pd-stage" aria-hidden="true"><pre ref="art" /></div>
</template>
