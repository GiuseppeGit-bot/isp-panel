import type { CapacitorConfig } from '@capacitor/cli';

const config: CapacitorConfig = {
  appId: 'it.wifire.technicians',
  appName: 'WiFire Tecnici',
  webDir: 'dist',
  android: {
    allowMixedContent: false,
  },
  plugins: {
    Camera: {
      presentationStyle: 'fullscreen',
    },
  },
};

export default config;
