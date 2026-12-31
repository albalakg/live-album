import { Comment, Fragment, Text, type VNode, type VNodeArrayChildren } from "vue";

export type DsSelectValue = string | number | boolean | null;

export interface DsSelectOption {
  value: DsSelectValue;
  label: string;
  disabled?: boolean;
  group?: string;
}

function textOf(node: VNode): string {
  const children = node.children;
  if (typeof children === "string") return children.trim();
  if (Array.isArray(children)) {
    return children
      .map((child) => {
        if (typeof child === "string" || typeof child === "number") return String(child);
        if (child && typeof child === "object" && "children" in child) return textOf(child as VNode);
        return "";
      })
      .join("")
      .trim();
  }
  return "";
}

function asNodes(children: VNode["children"]): VNode[] {
  if (!children) return [];
  if (typeof children === "string") return [];
  if (Array.isArray(children)) return children.filter((c): c is VNode => !!c && typeof c === "object") as VNode[];
  if (typeof children === "object" && "default" in (children as object)) {
    const slot = (children as { default?: () => VNodeArrayChildren }).default;
    return slot ? asNodes(slot() as VNode["children"]) : [];
  }
  return [];
}

export function parseOptionNodes(nodes: VNode[] | undefined, group?: string): DsSelectOption[] {
  const out: DsSelectOption[] = [];
  if (!nodes) return out;
  for (const node of nodes) {
    if (!node || node.type === Comment || node.type === Text) continue;
    if (node.type === Fragment) {
      out.push(...parseOptionNodes(asNodes(node.children), group));
      continue;
    }
    const tag = typeof node.type === "string" ? node.type : "";
    if (tag === "optgroup") {
      const label = String(node.props?.label ?? "");
      out.push(...parseOptionNodes(asNodes(node.children), label));
      continue;
    }
    if (tag === "option") {
      const props = node.props || {};
      const hasValue = Object.prototype.hasOwnProperty.call(props, "value");
      const value = (hasValue ? props.value : textOf(node)) as DsSelectValue;
      const disabled = props.disabled === "" || props.disabled === true || props.disabled === "disabled";
      out.push({
        value: value === undefined ? "" : value,
        label: textOf(node) || String(value ?? ""),
        disabled,
        group,
      });
    }
  }
  return out;
}

export function valuesMatch(a: unknown, b: unknown): boolean {
  if (Object.is(a, b)) return true;
  if (a == null || b == null) return a == null && b == null;
  return String(a) === String(b);
}

export function nativeChangeEvent(value: unknown): Event {
  const stringValue = value == null ? "" : String(value);
  const target = {
    value: stringValue,
  };
  return {
    target,
    currentTarget: target,
  } as unknown as Event;
}
