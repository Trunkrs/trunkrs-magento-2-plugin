import React from 'react'

import ConnectButton, { LoginResult } from '../ConnectButton'

import './ConnectionPanel.scss'

interface ConnectionPanelProps {
  loading?: boolean
  disabled?: boolean
  onLoginDone?: (result: LoginResult) => void | Promise<void>
}

const ConnectionPanel: React.FC<ConnectionPanelProps> = ({
  loading,
  disabled,
  onLoginDone,
}) => (
  <div className="tr-mage-connectionPanel">
    <span className="tr-mage-panelHeader">
      <p>Platform connectie</p>
    </span>
    <span className="tr-mage-panelContent">
      <span className="tr-mage-connectionStatus">
        <h3>Niet verbonden met Trunkrs</h3>
        <p>
          Verbind uw winkel met het Trunkrs platform om te beginnen met
          verzenden.
        </p>
      </span>

      <span>
        {disabled ? (
          <p>
            U heeft geen rechten om deze winkel met Trunkrs te verbinden. Vraag
            een beheerder om het recht &quot;Trunkrs: connect and
            settings&quot;.
          </p>
        ) : (
          <ConnectButton loading={loading} onLoginDone={onLoginDone} />
        )}
      </span>
    </span>
  </div>
)

export default ConnectionPanel
