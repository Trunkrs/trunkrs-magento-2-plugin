import Axios from 'axios'

import constants from '../../shared/constants'

interface IntegrationResponse {
  integrationId: string
  organizationName: string
  accessToken: string
}

export const doShippingReqisterRequest = async (
  userAccessToken: string,
  orgId: string,
  domainName: string,
  meta: { [key: string]: string },
): Promise<IntegrationResponse> => {
  const { data } = await Axios.request<IntegrationResponse>({
    method: 'POST',
    baseURL: constants.apiBaseUrl,
    url: 'integrations',
    headers: {
      Authorization: `Bearer ${userAccessToken}`,
      'X-Organization-Id': orgId,
    },
    data: {
      type: 'Magento2',
      name: window.location.hostname,
      version: 1,
      meta,
      magento: {
        shopDomain: domainName,
        accessToken: userAccessToken,
      },
    },
  })

  return data
}

const postAdminForm = async (
  url: string,
  formKey: string,
  fields: { [key: string]: string },
): Promise<void> => {
  // Admin controller: Magento validates the admin session, the form key and the ACL.
  const body = new URLSearchParams({
    ...fields,
    form_key: formKey,
    isAjax: 'true',
  })

  const { data } = await Axios.request<{ success?: boolean }>({
    method: 'POST',
    url,
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'X-Requested-With': 'XMLHttpRequest',
    },
    data: body.toString(),
  })

  // Magento answers an expired admin session with HTTP 200 and { ajaxExpired: 1 },
  // so only an explicit success counts as saved.
  if (!data || data.success !== true) {
    throw new Error('Saving the Trunkrs settings failed')
  }
}

export const doConfigureRequest = async (
  accessToken: string,
  orgId: string,
  orgName: string,
  integrationId: string,
  saveIntegrationUrl: string,
  formKey: string,
): Promise<void> =>
  postAdminForm(saveIntegrationUrl, formKey, {
    accessToken,
    integrationId,
    organizationId: orgId,
    organizationName: orgName,
  })

export const doDisableAutoShipmentCreation = async (
  disableAutoShipment: boolean,
  disableAutoShipmentUrl: string,
  formKey: string,
): Promise<void> =>
  postAdminForm(disableAutoShipmentUrl, formKey, {
    disableAutoShipment: disableAutoShipment ? '1' : '0',
  })
