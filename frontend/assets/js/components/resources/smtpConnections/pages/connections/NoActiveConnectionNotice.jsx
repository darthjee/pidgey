/**
 * Notice that the integration cannot send because none of its SMTP connections is active.
 *
 * @description Rendered above the integration's SMTP connections, including when the list is empty.
 * @param {object} props - Component props.
 * @param {Array<{active: boolean}>} props.connections - The integration's connections.
 * @returns {React.ReactElement|null} The notice, or `null` when a connection is active.
 */
export default function NoActiveConnectionNotice({ connections }) {
  if (connections.some((connection) => connection.active)) {
    return null;
  }

  return (
    <div className="alert alert-warning">
      This integration has no active SMTP connection: it cannot send until one is activated.
    </div>
  );
}
