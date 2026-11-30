import React, { useCallback } from 'react'
import { AxiosError } from 'axios'

import ConfigContext, { Configuration } from './index'
import {
  doConfigureRequest,
  doDisableAutoShipmentCreation,
  doShippingReqisterRequest,
} from './helpers'

const initialConfigText = document.getElementById('__tr-mage-settings__')
  ?.innerText as string
const initialConfig = initialConfigText ? JSON.parse(initialConfigText) : {}

const noPermissionMessage =
  'U heeft geen rechten om de Trunkrs-koppeling te beheren. Vraag een beheerder om het recht "Trunkrs: connect and settings".'

const ConfigProvider: React.FC = ({ children }) => {
  const [isWorking, setWorking] = React.useState(false)
  const [error, setError] = React.useState<string | null>(null)
  const [config, setConfig] = React.useState<Configuration>(initialConfig)
  const [disableAutoShipmentCreation, setDisable] = React.useState(
    initialConfig.disableAutoShipment,
  )

  const prepareConfig = React.useCallback(
    async (accessToken: string, orgId: string): Promise<void> => {
      if (!config.canManage) {
        setError(noPermissionMessage)
        return
      }

      try {
        setError(null)
        setWorking(true)

        const pluginDetes = await doShippingReqisterRequest(
          accessToken,
          orgId,
          config.domainName,
          config.metaBag,
        )

        await doConfigureRequest(
          pluginDetes.accessToken,
          orgId,
          pluginDetes.organizationName,
          pluginDetes.integrationId,
          config.saveIntegrationUrl,
          config.formKey,
        )

        setConfig({
          ...config,
          isConfigured: true,
          details: {
            integrationId: pluginDetes.integrationId,
            organizationId: orgId,
            organizationName: pluginDetes.organizationName,
          },
        })
      } catch (requestError) {
        console.error(requestError as AxiosError)
        setError(
          'Verbinden is niet gelukt. Ververs de pagina, controleer of u nog bent ingelogd en probeer het opnieuw.',
        )
      } finally {
        setWorking(false)
      }
    },
    [config],
  )

  const onDisableAutoShipment = useCallback(async () => {
    if (!config.canManage) {
      setError(noPermissionMessage)
      return
    }

    setError(null)
    const nextValue = !disableAutoShipmentCreation
    setDisable(nextValue)

    try {
      await doDisableAutoShipmentCreation(
        nextValue,
        config.disableAutoShipmentUrl,
        config.formKey,
      )
    } catch (requestError) {
      // Not saved (e.g. no permission or expired session): show the stored value again.
      setDisable(!nextValue)
      console.error(requestError as AxiosError)
      setError(
        'De instelling is niet opgeslagen. Ververs de pagina, controleer of u nog bent ingelogd en probeer het opnieuw.',
      )
    }
  }, [
    config.canManage,
    disableAutoShipmentCreation,
    config.disableAutoShipmentUrl,
    config.formKey,
  ])

  const contextValue = React.useMemo(
    () => ({
      isWorking,
      error,
      disableAutoShipmentCreation,
      config,
      prepareConfig,
      onDisableAutoShipment,
    }),
    [
      config,
      error,
      isWorking,
      disableAutoShipmentCreation,
      prepareConfig,
      onDisableAutoShipment,
    ],
  )

  return (
    <ConfigContext.Provider value={contextValue}>
      {children}
    </ConfigContext.Provider>
  )
}

export default ConfigProvider
