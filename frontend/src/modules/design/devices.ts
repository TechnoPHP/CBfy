/** Screen sizes for storefront previews (CSS pixels). */
export const DEVICES = {
  phone: { label: 'Phone', width: 390, height: 780 },
  tablet: { label: 'Tablet', width: 820, height: 1000 },
  desktop: { label: 'Desktop', width: 1280, height: 860 },
} as const

export type Device = keyof typeof DEVICES
