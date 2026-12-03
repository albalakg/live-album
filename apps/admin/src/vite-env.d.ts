/// <reference types="vite/client" />

interface ImportMetaEnv {
  readonly VITE_API_URL_LOCAL?: string;
  readonly VITE_API_URL_PROD?: string;
}

interface ImportMeta {
  readonly env: ImportMetaEnv;
}

declare module "*.vue" {
  import type { DefineComponent } from "vue";
  const component: DefineComponent<object, object, unknown>;
  export default component;
}
