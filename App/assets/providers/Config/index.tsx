import React from 'react'

export interface Configuration {
  isConfigured: boolean
  details: {
    integrationId: string
    organizationId: string
    organizationName: string
  }
  baseUrl: string
  domainName: string
  canManage: boolean
  formKey: string
  saveIntegrationUrl: string
  disableAutoShipmentUrl: string
  metaBag: { [key: string]: string }
  disableAutoShipment: boolean
}

export type ConfigContext = {
  isWorking: boolean
  error: string | null
  disableAutoShipmentCreation: boolean
  config: Configuration | null
  prepareConfig: (accessToken: string, orgId: string) => Promise<void>
  onDisableAutoShipment: () => Promise<void> | void
}

const ConfigContext = React.createContext<ConfigContext>({
  isWorking: false,
  error: null,
  disableAutoShipmentCreation: false,
  config: null,
  prepareConfig: () => {
    throw new Error('Not implemented!')
  },
  onDisableAutoShipment: () => {
    throw new Error('Not implemented!')
  },
})

export default ConfigContext
