<?php
function homeIcon(string $name): void
{
    echo '<svg class="icon" width="20" height="20" aria-hidden="true"><use href="#i-' . $name . '"/></svg>';
}
?>
<svg xmlns="http://www.w3.org/2000/svg" width="0" height="0" aria-hidden="true" style="position:absolute">
  <symbol id="i-menu" viewBox="0 0 24 24"><path d="M3 5h18M3 12h18M3 19h18"/></symbol>
  <symbol id="i-close" viewBox="0 0 24 24"><path d="m5 5 14 14M19 5 5 19"/></symbol>
  <symbol id="i-pin" viewBox="0 0 24 24"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/></symbol>
  <symbol id="i-whatsapp" viewBox="0 0 24 24">
    <path d="M4 17a9.5 9.5 0 1 1 3 3l-5 1.5Z"/>
    <path fill="currentColor" stroke="none" d="M8.3 6.9c-.6 0-1.5 1.2-1.5 2.4 0 2.2 3.5 7 8 7.7 1.3.2 2.8-.9 2.9-2.3 0-.5-2.6-1.7-2.9-1.6-.4.1-1.1 1.5-1.6 1.2-1.7-.7-3-2-3.6-3.2-.2-.4 1.1-1.1 1-1.6l-1-2.4c-.1-.3-.9-.2-1.3-.2Z"/>
  </symbol>
  <symbol id="i-mail" viewBox="0 0 24 24"><rect x="2" y="4.5" width="20" height="15" rx="2.5"/><path d="m3 6 9 7 9-7"/></symbol>
  <symbol id="i-phone" viewBox="0 0 24 24"><path d="m7.5 3 2.1 4.8-2 2.4a14 14 0 0 0 6.2 6.2l2.4-2 4.8 2.1v3c0 1-1 1.7-2 1.5C10.8 20 4 13.2 3 5c-.2-1 .5-2 1.5-2Z"/></symbol>
  <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M3 12h18m-7-7 7 7-7 7"/></symbol>
  <symbol id="i-chevron" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></symbol>
  <symbol id="i-sliders" viewBox="0 0 24 24"><path d="M3 7h3m5 0h10M3 17h10m5 0h3"/><circle cx="8.5" cy="7" r="2.5"/><circle cx="15.5" cy="17" r="2.5"/></symbol>
  <symbol id="i-car" viewBox="0 0 24 24"><path d="m4 10 2-5h12l2 5M2 9h2m16 0h2M4 10h16l2 3v5H2v-5Zm-1 8v2h3v-2m12 0v2h3v-2M5 14h2m10 0h2"/></symbol>
  <symbol id="i-km" viewBox="0 0 24 24"><path d="M4 19a10 10 0 1 1 16 0H4Zm8-5 5-5M5 12h1m6-6v1m6 5h1"/><circle cx="12" cy="14" r="1"/></symbol>
  <symbol id="i-fuel" viewBox="0 0 24 24"><path d="M2 21h13M4 21V5a2 2 0 0 1 2-2h5a2 2 0 0 1 2 2v16M4 10h9m0 3h2a2 2 0 0 1 2 2v2a2 2 0 1 0 4 0V8l-4-4m2 2v3h2"/></symbol>
  <symbol id="i-gear" viewBox="0 0 24 24"><path d="M5 7v10M12 7v10m7-10v5H5"/><circle cx="5" cy="5" r="2"/><circle cx="12" cy="5" r="2"/><circle cx="19" cy="5" r="2"/><circle cx="5" cy="19" r="2"/><circle cx="12" cy="19" r="2"/></symbol>
  <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 2 3.5 5v6c0 5.5 5 9.6 8.5 11 3.5-1.4 8.5-5.5 8.5-11V5ZM8 12l3 3 5-6"/></symbol>
  <symbol id="i-key" viewBox="0 0 24 24"><path d="M9 13a7 7 0 1 1 4 3l-2 2H8v3H3v-4Z"/><circle cx="16" cy="8" r="1.5"/></symbol>
</svg>
