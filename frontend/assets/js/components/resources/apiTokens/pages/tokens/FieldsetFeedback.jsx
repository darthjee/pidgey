/**
 * Error message of a checkbox group.
 *
 * @description Renders nothing when there is no error.
 * @param {object} props - Component props.
 * @param {string} [props.error] - The error message.
 * @returns {React.ReactElement|null} The feedback, or `null` when there is none.
 */
export default function FieldsetFeedback({ error }) {
  if (!error) {
    return null;
  }

  return <div className="invalid-feedback d-block">{error}</div>;
}
