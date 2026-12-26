import type { Page } from '@playwright/test';

export class Contraste {
    static failures(page: Page): Promise<string[]> {
        return page.evaluate(() => {
            const canvas = document.createElement('canvas').getContext('2d', { willReadFrequently: true })!;
            const rgba = (color: string): number[] => {
                canvas.clearRect(0, 0, 1, 1);
                canvas.fillStyle = color;
                canvas.fillRect(0, 0, 1, 1);

                return [...canvas.getImageData(0, 0, 1, 1).data];
            };
            const over = ([r, g, b, a]: number[], under: number[]): number[] => [r, g, b].map((channel, index) => (channel * a + under[index] * (255 - a)) / 255);
            const luminance = (color: number[]): number => {
                const [r, g, b] = color.map((channel) => (channel / 255 <= 0.04045 ? channel / 255 / 12.92 : ((channel / 255 + 0.055) / 1.055) ** 2.4));

                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            };
            const background = (element: Element | null): number[] => {
                if (!element) {
                    return [255, 255, 255];
                }

                const color = rgba(getComputedStyle(element).backgroundColor);

                return color[3] === 255 ? color.slice(0, 3) : over(color, background(element.parentElement));
            };

            return [...document.querySelectorAll('body *')].flatMap((element) => {
                const style = getComputedStyle(element);
                const text = [...element.childNodes].filter((node) => node.nodeType === Node.TEXT_NODE).map((node) => node.textContent?.trim()).join('');

                if (!text || !element.checkVisibility({ opacityProperty: true, visibilityProperty: true }) || element.closest(':disabled, [aria-hidden="true"], .sr-only')) {
                    return [];
                }

                const under = background(element);
                const [light, dark] = [luminance(over(rgba(style.color), under)), luminance(under)].sort((a, b) => b - a);
                const ratio = (light + 0.05) / (dark + 0.05);
                const isLarge = parseFloat(style.fontSize) >= 24 || (parseFloat(style.fontSize) >= 18.66 && Number(style.fontWeight) >= 700);

                return ratio < (isLarge ? 3 : 4.5) ? [`${ratio.toFixed(2)} em "${text.slice(0, 40)}" (${location.pathname})`] : [];
            });
        });
    }
}
